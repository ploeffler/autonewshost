/*
 * Two rules over the scripts of the workspace (plugin/autonewshost/assets/redaktion):
 *
 *   react-hooks/rules-of-hooks  a hook behind an early return breaks the page at runtime
 *                              ("Rendered more hooks than during the previous render",
 *                              React error #310, see #592).
 *   no-undef                   a name that nothing defines breaks the page at runtime as well:
 *                              a component that is not in the closure of the script
 *                              ("Element type is invalid", React error #130) or a plain
 *                              ReferenceError. Both are #592.
 *
 * The scripts are plain browser scripts without a build step: they read `wp` and the browser
 * globals, and app.js additionally hands its hint to the unit tests through `module`.
 *
 * Run from the root of the repository:
 *   tools/js-lint/node_modules/.bin/eslint --config tools/js-lint/eslint.config.mjs \
 *     --max-warnings 0 plugin/autonewshost/assets/redaktion
 */
import reactHooks from 'eslint-plugin-react-hooks';
import globals from 'globals';

export default [
        {
                files: [ 'plugin/autonewshost/assets/redaktion/**/*.js' ],
                languageOptions: {
                        ecmaVersion: 2022,
                        sourceType: 'script',
                        globals: { ...globals.browser, wp: 'readonly', module: 'writable' },
                },
                // Directives for rules that are not enabled here would count as unused.
                linterOptions: { reportUnusedDisableDirectives: 'off' },
                plugins: { 'react-hooks': reactHooks },
                rules: { 'react-hooks/rules-of-hooks': 'error', 'no-undef': 'error' },
        },
];
