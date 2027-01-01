/*
 * Only the rule react-hooks/rules-of-hooks runs over the scripts of the workspace
 * (plugin/autonewshost/assets/redaktion): a hook behind an early return breaks the page at
 * runtime ("Rendered more hooks than during the previous render", React error #310, see #592).
 * The scripts are plain browser scripts without a build step, so nothing else is checked here.
 *
 * Run from the root of the repository:
 *   tools/js-lint/node_modules/.bin/eslint --config tools/js-lint/eslint.config.mjs \
 *     --max-warnings 0 plugin/autonewshost/assets/redaktion
 */
import reactHooks from 'eslint-plugin-react-hooks';

export default [
        {
                files: [ 'plugin/autonewshost/assets/redaktion/**/*.js' ],
                languageOptions: { ecmaVersion: 2022, sourceType: 'script' },
                // Directives for rules that are not enabled here would count as unused.
                linterOptions: { reportUnusedDisableDirectives: 'off' },
                plugins: { 'react-hooks': reactHooks },
                rules: { 'react-hooks/rules-of-hooks': 'error' },
        },
];
