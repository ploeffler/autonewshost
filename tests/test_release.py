import tempfile
import unittest
from pathlib import Path

from scripts import release as rel


def projekt(version='0.2', notes=None):
    root = Path(tempfile.mkdtemp())
    (root / 'VERSION').write_text(version + '\n', encoding='utf-8')
    if notes is not None:
        (root / rel.NOTES).parent.mkdir(parents=True)
        (root / rel.NOTES).write_text(notes, encoding='utf-8')
    return root


PRS = [{'number': 7, 'title': 'Docker-Image'}, {'number': 9, 'title': 'Admin-Zugang'}]


class ReleaseTests(unittest.TestCase):
    def test_tag_schema(self):
        self.assertEqual(rel.tag_for('0.2'), 'v0.2')
        self.assertEqual(rel.tag_for('0.2.0'), 'v0.2')
        self.assertEqual(rel.tag_for('0.2.1'), 'v0.2.1')

    def test_vorabversion_und_unsinn_abgelehnt(self):
        for text in ('0.2-dev.1', 'v0.2', '', 'x', '0.2.0-rc.1'):
            with self.assertRaises(rel.ReleaseError, msg=text):
                rel.tag_for(text)

    def test_entwurf_ist_nicht_bereit(self):
        root = projekt(notes=rel.put_section('', '0.2', rel.draft_section('0.2', PRS)))
        ok, problems = rel.check(root, '0.2')
        self.assertFalse(ok)
        self.assertTrue(any('Entwurf' in p for p in problems))

    def test_freigegebene_notes_sind_bereit(self):
        text = rel.put_section('', '0.2', rel.draft_section('0.2', PRS)).replace(rel.ENTWURF + '\n', '')
        root = projekt(notes=text)
        self.assertEqual(rel.check(root, '0.2'), (True, []))
        self.assertIn('- Docker-Image (#7)', rel.notes_text(root, '0.2'))
        self.assertNotIn('## Version', rel.notes_text(root, '0.2'))

    def test_version_muss_passen(self):
        text = rel.put_section('', '0.2', rel.draft_section('0.2', PRS)).replace(rel.ENTWURF + '\n', '')
        ok, problems = rel.check(projekt('0.2.0-dev.3', text), '0.2')
        self.assertFalse(ok)
        self.assertTrue(any('VERSION' in p for p in problems))

    def test_fehlender_abschnitt(self):
        ok, problems = rel.check(projekt(notes='# Release Notes\n'), '0.2')
        self.assertFalse(ok)
        self.assertTrue(any('fehlt' in p for p in problems))

    def test_neuer_abschnitt_steht_oben_und_ersetzt_nichts(self):
        alt = rel.put_section('', '0.2', rel.draft_section('0.2', PRS))
        neu = rel.put_section(alt, '0.3', rel.draft_section('0.3', []))
        self.assertLess(neu.index('## Version 0.3'), neu.index('## Version 0.2'))
        self.assertIn('- Docker-Image (#7)', neu)
        again = rel.put_section(neu, '0.3', rel.draft_section('0.3', PRS))
        self.assertEqual(again.count('## Version 0.3'), 1)

    def test_bericht_urteil(self):
        text, ready = rel.report('0.2', True, [], True, [])
        self.assertTrue(ready)
        self.assertIn(rel.BEREIT, text)
        text, ready = rel.report('0.2', True, [{'number': 5, 'title': 'Absturz'}], True, [])
        self.assertFalse(ready)
        self.assertIn('#5 Absturz', text)
        self.assertFalse(rel.report('0.2', True, [], False, [])[1])


if __name__ == '__main__':
    unittest.main()
