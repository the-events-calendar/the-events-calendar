# The Events Calendar

Welcome to the official git repository for the WordPress plugin [The Events Calendar](http://wordpress.org/plugins/the-events-calendar/).

Please feel free to fork this repository and submit pull requests!

-----

We do have some guidelines that you should keep in mind while working with this repository:

1. **We have an internal release cycle and review pull requests once per cycle.** Unfortunately we can't guarantee a regular schedule for our review process, but please know that while it may take 1-2 months (at the most) before we review your request, we WILL review it.

2. **Please submit a detailed description with your pull request.** If we can't figure out what you're submitting, then we may close your request.

3. **We do not accept or handle support issues or bug reports here.** You may notice that we have disabled the Issues tab on this GitHub project. Please submit bug reports at [WordPress.org](http://wordpress.org/support/plugin/the-events-calendar). If you have purchased any of our premium add-ons, you may create an account and submit support requests at our [Premium Support Forums](http://evnt.is/kj).

4. **Please fork `main` and submit your pull requests against that branch.** This is the branch with the latest code we are working on. Pull requests will be re-targeted against the branch for the next appropriate release before merged.

5. **When developing apply `define('SCRIPT_DEBUG', true)` in your wp-config.php**. This will load unminified versions of our js assets and give you some debugging information in your dev console.

6. **Make yourself familiar with the dev folder, its readme and run the appropriate Grunt tasks before committing**. Js minification, css minification, debug code removal, linting and more should be performed as you develop. Its all done with the grunt tasks defined in the dev folder.

7. **Lastly: We don't recommend using the develop branch on production sites!** You’re welcome to give it a shot, but it is totally unrecommended - and we cannot provide any support if things go wrong. You’re on your own if you run develop code on your site.

That's all! please have fun and code responsibly :)

## Further Information

* **Official Release**: https://wordpress.org/plugins/the-events-calendar/
* **Readme**: https://github.com/the-events-calendar/the-events-calendar/blob/main/readme.txt
* **Website**: https://theeventscalendar.com/product/wordpress-events-calendar/
* **Support**: https://theeventscalendar.com/support
* **Documentation**: https://theeventscalendar.com/functions/

## Specs and planning

Work on this repository is planned before it is written, using
[OpenSpec](https://github.com/Fission-AI/OpenSpec). **This is enforced** — every
pull request is checked for a plan.

Plans do not live here. A TEC feature routinely spans several repositories, so a
spec kept in one of them is invisible from the others. They all live in one shared
store instead: [`the-events-calendar/plans`](https://github.com/the-events-calendar/plans).

### First time only

```bash
npm install -g @fission-ai/openspec
git clone git@github.com:the-events-calendar/plans.git ~/repos/tec-plans
openspec store register ~/repos/tec-plans --id tec-plans
openspec config set defaultStore tec-plans
```

The clone path is yours to choose. The `--id` is not — every command refers to the
store as `tec-plans`.

### Working on a ticket

1. **Create the change before writing code**, named after the ticket in lower
   case. OpenSpec requires kebab-case and rejects anything else, so the ticket
   `SOFT-1234` becomes the change `soft-1234`:
   `openspec new change soft-1234 --store tec-plans --description "what this does"`
2. Write the proposal, then commit and push it in the plans repo.
3. Branch as usual: `feat/SOFT-1234/short-desc`.
4. Implement. If the work shows the plan was wrong — it often does — update the
   change rather than letting the plan and the code drift apart.
5. Open the PR. The template asks for the change ID, and CI checks the plan exists
   and is still active.

Commands that read or write plans take `--store tec-plans`: `new change`,
`status`, `instructions`, `list`, `show`, `validate`, `archive`, `context` and
`doctor`. The `openspec store` commands manage registrations instead and take
`--id`, which is why the setup block above uses that.

Setting the store as OpenSpec's global default is part of the setup, not an
optional extra. The stock OpenSpec skills and the `/opsx:*` commands know
nothing about our store and act on whatever root resolves from the current
directory, and this repository has no `openspec/` root of its own — so without
the default they fail, or land the change in a stray root. The org-wide skills
repo's `install.sh` deliberately does not set it: it serves every StellarWP
brand. Confirm with `openspec context`, which should print `Using OpenSpec root:
tec-plans`. Pass the flag anyway; it is right whether or not the default is set.

### Where the rest is written down

This section covers what is specific to working here. The
[`openspec-workflow` skill](https://github.com/stellarwp/skills-se) covers the
workflow itself — writing a proposal worth reviewing and keeping it current — and
its TEC extension, `tec-openspec`, covers the shared store, the ticket-ID naming,
and archiving once (after the last repository merges, not per repo). Install it with:

The below will work only once the `stellarwp/skills-se` becomes public.

```text
/plugin marketplace add stellarwp/skills-se
/plugin install nexcess-se
```

## Running the tests

PHP tests use Codeception and wp-browser inside Docker. The test project is in `tests/the-events-calendar/` at the monorepo root.

### Setup

Start at the monorepo root with [Slic 3](https://github.com/stellarwp/slic) on your PATH. Register this worktree's `plugins/` as its own Slic stack. The adapter gathers the root test projects and their Composer files into `plugins/_tests/`. Install dev dependencies in that target and production dependencies in common and The Events Calendar.

```bash
unset SLIC_STACK SLIC_BIN
(cd plugins && slic here)
tools/slic-adapter/gather.sh plugins
cd plugins
slic interactive off
slic build-prompt off
slic build-subdir off

slic use the-events-calendar/common
slic composer install --no-dev
slic use the-events-calendar
slic composer install --no-dev
slic use _tests
slic composer install

slic up wordpress
slic wp theme install twentytwenty --activate
```

`gather.sh` overlays the root `tests/` tree onto the generated `plugins/_tests/tests/` directory, so deleted or renamed files can leave stale copies. For additions and edits, run just the gather command. After deletions or renames, remove only `plugins/_tests/tests/` and gather again. This preserves the Composer installation in `plugins/_tests/vendor/` and the Slic mount at `plugins/`.

Run this from the monorepo root.

```bash
rm -rf -- plugins/_tests/tests && tools/slic-adapter/gather.sh plugins
```

If you are in this worktree's `plugins/` directory, use the equivalent command there.

```bash
rm -rf -- _tests/tests && ../tools/slic-adapter/gather.sh .
```

Keep the generated `plugins/_tests/` copy out of commits. Run the following suite-specific setup from `plugins/` as needed.

```bash
slic up chrome                         # views_ui
slic wp plugin install elementor       # elementor_integration
slic wp plugin install wordpress-seo   # integrations_plugin_wordpress_seo
```

### Running a suite

From `plugins/`, pass the project owner and the unprefixed suite name to the adapter. Run one suite per command. To select a file, pass its path relative to the suite directory. Append `:method` to select one test.

```bash
../tools/slic-adapter/run.sh the-events-calendar category_colors_tec_integration Event_Category_Meta_Test.php
../tools/slic-adapter/run.sh the-events-calendar event_status_tec_integration Tribe/Events/Event_Status/Views/Single_ViewTest.php:it_should_render_single_notice_with_no_name_or_reason
```

Omit the final file argument to run the entire suite.

### Suites

| Suite | Covers | CI |
|---|---|---|
| `aggregatorv1` | Event Aggregator v1 REST endpoints | every PR |
| `blocks_editor_integration` | Block editor / Gutenberg blocks | every PR |
| `category_colors_tec_integration` | Category colors feature | PR, when changed files select it |
| `ct1_integration` | Custom Tables v1 schema and queries | every PR |
| `ct1_migration` | CT1 migration from the legacy meta storage | every PR |
| `ct1_multisite_integration` | CT1 under multisite | every PR |
| `ct1_wp_json_api` | WP REST API with CT1 enabled | every PR |
| `deprecated` | Deprecated functions and classes still resolve | every PR |
| `elementor_integration` | Elementor widgets (needs `elementor`) | every PR (separate workflow) |
| `embed_calendar_integration` | Calendar embed shortcode/block | every PR |
| `event_status_tec_integration` | Event status (cancelled/postponed) | PR, when changed files select it |
| `features` | Feature-flag layer | no |
| `integration` | General plugin integration | every PR |
| `integrations_plugin_wordpress_seo` | Yoast SEO compat (needs `wordpress-seo`, WP 6.9) | every PR (separate workflow) |
| `muintegration` | Multisite integration | every PR |
| `rest_tec_v1_integration` | `tec/v1` REST API | every PR (+ OpenAPI lint) |
| `restv1` | Legacy `tribe/events/v1` REST API | every PR |
| `rewrite_functional` | Permalinks and rewrite rules | every PR |
| `views_integration` | Views v2 rendering | every PR |
| `views_rest` | Views v2 REST responses | no — commented out of the matrix ("weird error with RBE changes") |
| `views_settings` | Views v2 settings | every PR |
| `views_ui` | Views v2 browser tests (needs Chrome container) | every PR |
| `views_v2_customizer_integration` | Views v2 Customizer styles | every PR |
| `views_widgets` | Views v2 widgets | every PR |
| `views_wpunit` | Views v2 unit-level | every PR |
| `wp_json_api` | Core WP REST API for TEC post types | every PR |
| `wpml_integration` | WPML compat | no |
| `wpunit` | Plugin unit tests | every PR |

The [root Tests workflow](../../.github/workflows/tests.yml) selects suites using the CI manifest and the changed files.

### How this differs from CI

- CI pins the WordPress version in the [Slic action](../../.github/actions/slic-tests/action.yml). Use the same version locally when reproducing a version-specific failure.
- CI appends `--ext DotReporter` for compact logs; skip it locally for readable output.
- CI's ssh-agent, composer cache and `docker network prune -f` steps are runner housekeeping with no local equivalent.
- After `rest_tec_v1_integration`, CI also lints the OpenAPI document. From `plugins/`, activate The Events Calendar with `slic wp plugin activate the-events-calendar`, set permalinks with `slic wp rewrite structure '/%postname%/' --hard`, and find the test site's URL with `slic stack info`. From `plugins/the-events-calendar/` on the host, run `npm ci` and pass the site's `/wp-json/tec/v1/docs/` URL to `npm run spectral --`.
