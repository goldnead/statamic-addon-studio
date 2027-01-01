#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * A dependency-free smoke test for addon-lint.
 *
 * Builds throwaway addon fixtures in a temp directory and asserts that specific rules fire
 * (or stay silent) on them. Run it after touching src/ or rules/:
 *
 *   php tools/addon-lint/tests/smoke.php
 */

namespace StatamicAddonStudio\Lint;

$base = dirname(__DIR__);

foreach (['Severity', 'Finding', 'Rule', 'AbstractRule', 'AddonContext', 'Config', 'Report', 'Linter', 'Reporter', 'RuleRegistry'] as $class) {
    require_once $base.'/src/'.$class.'.php';
}

$linter = RuleRegistry::all($base.'/rules');

/**
 * A throwaway icon set, so `ui.icon-name-exists` has one that is always there.
 *
 * Without this the rule falls back to `playground/vendor/statamic/cms/…/svg/icons`
 * (see `IconNameExistsRule::iconSet`), and the two icon checks below go red
 * whenever the playground has no vendor directory at that moment — a fresh clone,
 * a `composer install` still running, a copy of `tools/addon-lint` run from
 * somewhere else. A suite whose colour depends on a sibling checkout is not a
 * gate; it is a coin toss, and the failures it produces get ignored on sight.
 *
 * Exactly the names the checks below need to exist, and no others. `chart-pie`
 * and `check` are absent on purpose — their checks assert a finding, and an icon
 * set that held everything would make both pass for the wrong reason. The two
 * arrows are present because the rule really does read the string literals out of
 * a bound `:icon`, so what "a comparison operand is not mistaken for an icon
 * name" pins is that `asc` — which is NOT in here — stays unread.
 */
$iconSet = sys_get_temp_dir().'/addon-lint-icons-'.bin2hex(random_bytes(6));
@mkdir($iconSet, 0777, true);

foreach (['plus', 'arrow-up', 'arrow-down'] as $icon) {
    file_put_contents($iconSet.'/'.$icon.'.svg', '<svg></svg>');
}

putenv('STATAMIC_ICON_SET='.$iconSet);

register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($iconSet)));

$passed = 0;
$failed = [];

/** Build a fixture addon from a path => contents map and return its lint report. */
function lint(Linter $linter, array $files): Report
{
    $root = sys_get_temp_dir().'/addon-lint-smoke-'.bin2hex(random_bytes(6));

    foreach ($files as $path => $contents) {
        $full = $root.'/'.$path;
        @mkdir(dirname($full), 0777, true);
        file_put_contents($full, $contents);
    }

    $addon = new AddonContext($root);
    $report = $linter->run($addon, Config::forAddon($addon));

    exec('rm -rf '.escapeshellarg($root));

    return $report;
}

function fires(Report $report, string $ruleId): bool
{
    foreach ($report->findings as $finding) {
        if ($finding->ruleId === $ruleId) {
            return true;
        }
    }

    return false;
}

function check(string $label, bool $condition): void
{
    global $passed, $failed;

    if ($condition) {
        $passed++;

        return;
    }

    $failed[] = $label;
}

$goodComposer = json_encode([
    'name' => 'acme/statamic-thing',
    'type' => 'statamic-addon',
    'license' => 'MIT',
    'require' => ['php' => '^8.2', 'statamic/cms' => '^6.0'],
    'autoload' => ['psr-4' => ['Acme\\Thing\\' => 'src']],
    'extra' => [
        'statamic' => ['name' => 'Thing', 'description' => 'A thing that does a thing for Statamic sites.'],
        'laravel' => ['providers' => ['Acme\\Thing\\ServiceProvider']],
    ],
], JSON_PRETTY_PRINT);

$provider = "<?php\nnamespace Acme\\Thing;\nclass ServiceProvider extends \\Statamic\\Providers\\AddonServiceProvider {}\n";

// --- structure -------------------------------------------------------------

$report = lint($linter, ['composer.json' => $goodComposer, 'src/ServiceProvider.php' => $provider]);
check('valid composer.json does not trip structure.statamic-metadata', ! fires($report, 'structure.statamic-metadata'));
check('valid composer.json does not trip structure.service-provider', ! fires($report, 'structure.service-provider'));
check('valid composer.json does not trip structure.composer-type', ! fires($report, 'structure.composer-type'));
check('valid composer.json does not trip structure.psr4-src', ! fires($report, 'structure.psr4-src'));

$internal = ['tests/ExampleTest.php' => '<?php', 'MARKETPLACE.md' => '# Price', 'art/cover.png' => 'png'];
$report = lint($linter, $internal + ['.gitattributes' => "/tests export-ignore\n"]);
check('MARKETPLACE.md and art/ shipped in the download is reported', fires($report, 'structure.gitattributes'));
$report = lint($linter, $internal + ['.gitattributes' => "/tests export-ignore\n/art export-ignore\n/MARKETPLACE.md export-ignore\n"]);
check('export-ignored MARKETPLACE.md and art/ do not trip structure.gitattributes', ! fires($report, 'structure.gitattributes'));

$report = lint($linter, ['composer.json' => '{"name":"acme/thing"}']);
check('missing extra.statamic is reported', fires($report, 'structure.statamic-metadata'));
check('missing provider is reported', fires($report, 'structure.service-provider'));

$report = lint($linter, [
    'composer.json' => json_encode([
        'name' => 'acme/thing',
        'require' => ['acme/sibling' => '^1.0'],
        'repositories' => [['type' => 'vcs', 'url' => 'https://github.com/acme/sibling']],
    ]),
]);
check('a repositories block on a library is a blocker', fires($report, 'release.resolvable-dependencies'));

// --- ui / build ------------------------------------------------------------

$viteGood = "import statamic from '@statamic/cms/vite-plugin';\nimport laravel from 'laravel-vite-plugin';\n";
$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/ServiceProvider.php' => $provider,
    'vite.config.js' => $viteGood,
    'resources/js/cp.js' => "console.info('hi');\n",
]);
check('a correct vite config is accepted', ! fires($report, 'ui.vite-config'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'vite.config.js' => "import laravel from 'laravel-vite-plugin';\n",
    'resources/js/cp.js' => "export default {};\n",
]);
check('a vite config without the statamic plugin is reported', fires($report, 'ui.vite-config'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'webpack.mix.js' => "mix.js('resources/js/cp.js', 'dist');\n",
    'resources/js/cp.js' => "export default {};\n",
]);
check('laravel mix is reported', fires($report, 'ui.vite-config'));

// --- native ui -------------------------------------------------------------

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'resources/views/cp/index.blade.php' => "@extends('statamic::layout')\n@section('content')\n@endsection\n",
]);
check('a v5 blade page shell is reported', fires($report, 'ui.legacy-blade-shell'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'resources/js/pages/Index.vue' => "<template><div class=\"bg-white max-w-7xl\"><button>Go</button></div></template>\n",
]);
check('non-themeable colour is reported', fires($report, 'ui.themeable-colors'));
check('custom width container is reported', fires($report, 'ui.page-width'));

// ui-vocabulary §2.3: the narrow detail width is core's own, but only with the opt-in attribute.
$report = lint($linter, [
    'composer.json' => $goodComposer,
    'resources/js/pages/Show.vue' => "<template><div class=\"max-w-5xl 3xl:max-w-6xl mx-auto\" data-max-width-wrapper></div></template>\n",
]);
check('the narrow detail container is accepted', ! fires($report, 'ui.page-width'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'resources/js/pages/Show.vue' => "<template><div class=\"max-w-5xl 3xl:max-w-6xl mx-auto\"></div></template>\n",
]);
check('the narrow detail container without data-max-width-wrapper is reported', fires($report, 'ui.page-width'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'resources/js/pages/Show.vue' => "<template><div class=\"max-w-5xl mx-auto\" data-max-width-wrapper></div></template>\n",
]);
check('a lone max-w-5xl is still reported', fires($report, 'ui.page-width'));

// The breakpoint-less single-column grid utility: a cross-addon collision that
// is invisible when one addon is checked alone, and one that a comment naming
// the class re-creates all by itself.
$report = lint($linter, [
    'composer.json' => $goodComposer,
    'resources/js/pages/Index.vue' => "<template><div class=\"grid grid-cols-1 sm:grid-cols-2\"></div></template>\n",
]);
check('the bare single-column grid utility is reported', fires($report, 'ui.bare-single-column-grid'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'resources/js/pages/Index.vue' => "<template><!-- deliberately no grid-cols-1 here --><div class=\"grid sm:grid-cols-2\"></div></template>\n",
]);
check('naming the class in a comment is reported too', fires($report, 'ui.bare-single-column-grid'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'resources/js/pages/Index.vue' => "<template><div class=\"grid sm:grid-cols-2 lg:grid-cols-3 *:min-w-0\"></div></template>\n",
]);
check('a grid without the bare utility is accepted', ! fires($report, 'ui.bare-single-column-grid'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'resources/js/pages/Index.vue' => "<template><div class=\"grid sm:grid-cols-1 lg:grid-cols-12\"></div></template>\n",
]);
check('a variant-prefixed single-column grid is accepted', ! fires($report, 'ui.bare-single-column-grid'));

$scriptSetupFieldtype = <<<'VUE'
<template><ui-input :read-only="isReadOnly" :model-value="value" @update:model-value="update" /></template>
<script setup>
import { Fieldtype } from '@statamic/cms';
const props = defineProps(Fieldtype.props);
const emit = defineEmits(Fieldtype.emits);
const { update, expose, isReadOnly } = Fieldtype.use(emit, props);
defineExpose(expose);
</script>
VUE;

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'resources/js/components/ThingFieldtype.vue' => $scriptSetupFieldtype,
]);
check('a correct script-setup fieldtype is accepted', ! fires($report, 'ui.fieldtype-contract'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'resources/js/components/ThingFieldtype.vue' => str_replace('defineExpose(expose);', '', $scriptSetupFieldtype),
]);
check('a script-setup fieldtype without defineExpose is reported', fires($report, 'ui.fieldtype-contract'));

$optionsApiFieldtype = <<<'VUE'
<template><ui-input :read-only="isReadOnly" /></template>
<script>
import { FieldtypeMixin } from '@statamic/cms';
export default { mixins: [FieldtypeMixin] };
</script>
VUE;

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'resources/js/components/ThingFieldtype.vue' => $optionsApiFieldtype,
]);
check('an options-api fieldtype is not asked for defineExpose', ! fires($report, 'ui.fieldtype-contract'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'resources/js/pages/Preview.vue' => "<template><iframe :srcdoc=\"html\" /></template>\n",
]);
check('an unsandboxed iframe is reported', fires($report, 'ui.unsandboxed-iframe'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'resources/js/pages/Preview.vue' => "<template><iframe sandbox=\"\" :srcdoc=\"html\" /></template>\n",
]);
check('a sandboxed iframe is accepted', ! fires($report, 'ui.unsandboxed-iframe'));

// --- ui.listing-component --------------------------------------------------
//
// The rule wants raw `<table>` markup. Vue tags are case-sensitive, so core's own
// `<Table>` / `<TableRow>` / `<TableCell>` from @statamic/cms/ui are a different tag
// than the element — matching case-insensitively turned every correct use of the
// component into a major (statamic-webhook-manager deliveries/Show.vue, 05.09.2026).

$coreTable = <<<'VUE'
<Table>
    <TableColumns>
        <TableColumn>Event</TableColumn>
        <TableColumn class="text-end">Status</TableColumn>
    </TableColumns>
    <TableRows>
        <TableRow
            v-for="row in rows"
            :key="row.id"
        >
            <TableCell>{{ row.event }}</TableCell>
            <TableCell><Badge :text="row.status" /></TableCell>
        </TableRow>
    </TableRows>
</Table>
VUE;

$report = lint($linter, vue($coreTable));
check('core <Table> components are not a hand-built table', ! fires($report, 'ui.listing-component'));

$report = lint($linter, vue('<Table />'));
check('a self-closing core <Table /> is not a hand-built table', ! fires($report, 'ui.listing-component'));

$report = lint($linter, vue("<ListingTableHead />\n<ListingTableBody />"));
check('the core ListingTable* family is not a hand-built table', ! fires($report, 'ui.listing-component'));

$rawTable = <<<'HTML'
<table class="w-full">
    <thead>
        <tr><th>Event</th><th>Status</th></tr>
    </thead>
    <tbody>
        <tr v-for="row in rows" :key="row.id"><td>{{ row.event }}</td><td>{{ row.status }}</td></tr>
    </tbody>
</table>
HTML;

$report = lint($linter, vue($rawTable));
check('a raw HTML <table> is still reported', fires($report, 'ui.listing-component'));

$report = lint($linter, vue("<thead>\n    <tr><th>Event</th></tr>\n</thead>"));
check('a raw <thead> without its <table> is still reported', fires($report, 'ui.listing-component'));

$report = lint($linter, vue($coreTable."\n".$rawTable));
check('a raw <table> next to a core <Table> is still reported', fires($report, 'ui.listing-component'));

// Blade CP views go through the same rule, and there the distinction does not
// exist: the browser's HTML parser lower-cases every tag name, so `<Table>` in a
// Blade view is the `<table>` element and a PascalCase component could not
// resolve there at all. Both spellings have to fire, and `<Table>` is the one
// that would silently slip through if the Vue-only rule were applied to Blade
// as well — which is what the first version of this fix did.
$blade = fn (string $tag) => [
    'composer.json' => $goodComposer,
    'resources/views/cp/index.blade.php' => "<ui-panel>\n    <{$tag}>\n        <TR><TD>Event</TD></TR>\n    </{$tag}>\n</ui-panel>\n",
];

check('an upper-case <TABLE> in a Blade CP view is reported', fires(lint($linter, $blade('TABLE')), 'ui.listing-component'));
check('a capitalised <Table> in a Blade CP view is reported too', fires(lint($linter, $blade('Table')), 'ui.listing-component'));
check('a lower-case <table> in a Blade CP view is reported', fires(lint($linter, $blade('table')), 'ui.listing-component'));

// AddonContext collects files by their lower-cased extension, so `Index.VUE` is
// an Inertia page. If the rule decided by a case-sensitive `.vue` it would read
// that file as Blade and let core's `<Table>` through — the same casing mistake
// one layer up that this whole fix is about.
$report = lint($linter, [
    'composer.json' => $goodComposer,
    'resources/js/pages/Index.VUE' => "<template>\n".$coreTable."\n</template>\n",
]);
check('an upper-case .VUE extension is still read as a Vue file', ! fires($report, 'ui.listing-component'));

// --- code ------------------------------------------------------------------

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Thing.php' => "<?php\nnamespace Acme\\Thing;\nuse Statamic\\Facades\\YAML;\nclass Thing { public function save() { return YAML::dump([]); } public function dump(): void {} }\n",
]);
check('YAML::dump() is not mistaken for a debug call', ! fires($report, 'code.debug-leftovers'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Thing.php' => "<?php\nnamespace Acme\\Thing;\nclass Thing { public function go() { dd(\$this); } }\n",
]);
check('a real dd() is reported', fires($report, 'code.debug-leftovers'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Http/Controllers/SettingsController.php' => "<?php\nnamespace Acme\\Thing\\Http\\Controllers;\nclass SettingsController { public function index() { return \\Inertia::render('Settings', ['config' => config('thing')]); } }\n",
]);
check('handing a whole config file to the view is reported', fires($report, 'code.secrets-to-frontend'));

// --- code.silent-query-exception -------------------------------------------
// Shape of statamic-funnels/src/Support/MailTrigger.php before 02.09.2026: every
// database error read as "already sent", so the mail was silently never sent.

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Support/MailTrigger.php' => "<?php\nnamespace Acme\\Thing\\Support;\nuse Illuminate\\Database\\QueryException;\nclass MailTrigger { public function trigger(): bool { try { \$d = Delivery::create(['a' => 1]); } catch (QueryException) { // Schon ausgeloest.\n return false; } return true; } }\n",
]);
check('a QueryException catch that inspects nothing is reported', fires($report, 'code.silent-query-exception'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Support/MailTrigger.php' => "<?php\nnamespace Acme\\Thing\\Support;\nuse Illuminate\\Database\\QueryException;\nclass MailTrigger { public function trigger(): bool { try { \$d = Delivery::create(['a' => 1]); } catch (QueryException \$e) { if (\$e->getCode() !== '23000') { throw \$e; } return false; } return true; } }\n",
]);
check('a QueryException catch that checks the SQLSTATE is accepted', ! fires($report, 'code.silent-query-exception'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Support/Recorder.php' => "<?php\nnamespace Acme\\Thing\\Support;\nuse Illuminate\\Database\\QueryException;\nclass Recorder { public function record(): void { try { Row::create([]); } catch (QueryException \$e) { report(\$e); } } }\n",
]);
check('a QueryException catch that reports is accepted', ! fires($report, 'code.silent-query-exception'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'tests/Feature/DuplicateTest.php' => "<?php\nuse Illuminate\\Database\\QueryException;\nit('rejects a duplicate', function () { try { Row::create([]); } catch (QueryException) { \$hit = true; } });\n",
]);
check('a QueryException catch in the test suite is not the addon shipping one', ! fires($report, 'code.silent-query-exception'));

// --- code.cp-index-setup-guard ---------------------------------------------
// Shape of statamic-assessments and statamic-clientrooms on 03.09.2026: the
// addons shipped, their migrations never ran, and the first query in index()
// answered /cp/assessments and /cp/client-rooms with HTTP 500.

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Http/Controllers/Cp/ThingController.php' => "<?php\nnamespace Acme\\Thing\\Http\\Controllers\\Cp;\nclass ThingController { public function index() { \$rows = Thing::query()->orderBy('title')->get(); return \\Inertia::render('thing::Index', ['rows' => \$rows]); } }\n",
]);
check('an unguarded CP index query is reported', fires($report, 'code.cp-index-setup-guard'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Http/Controllers/Cp/ThingController.php' => "<?php\nnamespace Acme\\Thing\\Http\\Controllers\\Cp;\nuse Illuminate\\Support\\Facades\\Schema;\nclass ThingController { public function index() { if (! Schema::hasTable('things')) { \\Log::error('no table'); return \\Inertia::render('thing::SetupRequired'); } return \\Inertia::render('thing::Index', ['rows' => Thing::query()->get()]); } }\n",
]);
check('a CP index that checks hasTable first is accepted', ! fires($report, 'code.cp-index-setup-guard'));

// The false negative that let statamic-clientrooms pass on 03.09.2026: an
// unrelated class_exists() 430 lines below index() excused the page that threw.
$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Http/Controllers/Cp/RoomsController.php' => "<?php\nnamespace Acme\\Thing\\Http\\Controllers\\Cp;\nclass RoomsController { public function index() { return \\Inertia::render('rooms::Index', ['hasAny' => Room::query()->exists()]); } public function link(\$room) { if (! class_exists('\\\\Other\\\\Contact')) { return null; } return 1; } }\n",
]);
check('a guard in another method does not excuse index()', fires($report, 'code.cp-index-setup-guard'));

// Half the family reads its listings through a repository. The table is just as
// missing one indirection away.
$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Http/Controllers/Cp/OverviewController.php' => "<?php\nnamespace Acme\\Thing\\Http\\Controllers\\Cp;\nclass OverviewController { public function index(\$repo) { \$n = \$repo->countActive(); return \\Inertia::render('thing::Overview', ['n' => \$n]); } }\n",
]);
check('an unguarded repository count in a CP index is reported', fires($report, 'code.cp-index-setup-guard'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Http/Controllers/Cp/RegistryController.php' => "<?php\nnamespace Acme\\Thing\\Http\\Controllers\\Cp;\nclass RegistryController { public function index(\$request) { \$input = \$request->all(); return \\Inertia::render('thing::Registry', ['presets' => \$this->presets, 'input' => \$input]); } }\n",
]);
check('a CP index that touches no database is left alone', ! fires($report, 'code.cp-index-setup-guard'));

// A guard that runs after the query protects nothing. Asking only whether the
// pattern occurs somewhere in the body makes the rule passable with an unrelated
// class_exists() — presence of a word instead of a protected query.
$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Http/Controllers/Cp/LateController.php' => "<?php\nnamespace Acme\\Thing\\Http\\Controllers\\Cp;\nclass LateController { public function index() { \$rows = Thing::query()->get(); \$extra = class_exists('\\\\Other\\\\Thing') ? 1 : 0; return \\Inertia::render('thing::Index', ['rows' => \$rows, 'extra' => \$extra]); } }\n",
]);
check('a guard that comes after the query is still reported', fires($report, 'code.cp-index-setup-guard'));

// A guard that is only talked about is not a guard. Both of these acquitted the
// method while the body was searched as raw text.
$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Http/Controllers/Cp/CommentController.php' => "<?php\nnamespace Acme\\Thing\\Http\\Controllers\\Cp;\nclass CommentController { public function index() { /* Schema::hasTable('things') would be nice here */ return \\Inertia::render('thing::Index', ['rows' => Thing::query()->get()]); } }\n",
]);
check('a guard that exists only in a comment is reported', fires($report, 'code.cp-index-setup-guard'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Http/Controllers/Cp/StringController.php' => "<?php\nnamespace Acme\\Thing\\Http\\Controllers\\Cp;\nclass StringController { public function index() { \$hint = 'call Schema::hasTable() first'; return \\Inertia::render('thing::Index', ['rows' => Thing::query()->get(), 'hint' => \$hint]); } }\n",
]);
check('a guard that exists only inside a string is reported', fires($report, 'code.cp-index-setup-guard'));

// The standard is not "the page must not crash", it is "and the reason must not
// disappear". An empty state that logs nothing is worse than the 500.
$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Http/Controllers/Cp/MuteController.php' => "<?php\nnamespace Acme\\Thing\\Http\\Controllers\\Cp;\nuse Illuminate\\Support\\Facades\\Schema;\nclass MuteController { public function index() { if (! Schema::hasTable('things')) { return \\Inertia::render('thing::SetupRequired'); } return \\Inertia::render('thing::Index', ['rows' => Thing::query()->get()]); } }\n",
]);
check('a guard that tells nobody is reported', fires($report, 'code.cp-index-setup-guard'));

// The studio's own idiom: the controller stays quiet because Setup::guard() does
// the logging one file over.
$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Support/Setup.php' => "<?php\nnamespace Acme\\Thing\\Support;\nuse Illuminate\\Support\\Facades\\Log;\nuse Illuminate\\Support\\Facades\\Schema;\nfinal class Setup { public static function guard(string \$title, string ...\$tables) { \$missing = array_filter(\$tables, fn (\$t) => ! Schema::hasTable(\$t)); if (\$missing === []) { return null; } Log::error('missing: '.implode(', ', \$missing)); return \\Inertia::render('thing::SetupRequired'); } }\n",
    'src/Http/Controllers/Cp/DelegatingController.php' => "<?php\nnamespace Acme\\Thing\\Http\\Controllers\\Cp;\nuse Acme\\Thing\\Support\\Setup;\nclass DelegatingController { public function index() { if (\$s = Setup::guard('Things', 'things')) { return \$s; } return \\Inertia::render('thing::Index', ['rows' => Thing::query()->get()]); } }\n",
]);
check('Setup::guard() whose own class logs is accepted', ! fires($report, 'code.cp-index-setup-guard'));

// --- code.cp-detail-setup-guard --------------------------------------------
// Ticket backlog-cp-detailseiten-ohne-leerzustand, Teil 3: index() was guarded,
// the page one click further still answered 500.

$detail = fn (string $routes, string $method) => lint($linter, [
    'composer.json' => $goodComposer,
    'routes/cp.php' => "<?php\nuse Acme\\Thing\\Http\\Controllers\\Cp\\ThingController;\n{$routes}\n",
    'src/Http/Controllers/Cp/ThingController.php' => "<?php\nnamespace Acme\\Thing\\Http\\Controllers\\Cp;\nclass ThingController { {$method} }\n",
]);
$bound = "public function edit(Request \$request, Thing \$thing) { return \$thing; }";
$byId = "public function edit(int \$thing) { \$t = Thing::query()->findOrFail(\$thing); return \$t; }";
$route = "Route::get('things/{thing}/edit', [ThingController::class, 'edit'])->name('thing.edit');";

check('a bound detail route without middleware is reported', fires($detail($route, $bound), 'code.cp-detail-setup-guard'));
check('a querying detail method without a guard is reported', fires($detail($route, $byId), 'code.cp-detail-setup-guard'));
check('a guard in the body does not help a bound model', fires($detail($route, str_replace('{ return', "{ if (\$s = Setup::guard('T', 'things')) { return \$s; } return", $bound)), 'code.cp-detail-setup-guard'));
check('Setup::guard() before the query is accepted for a plain id', ! fires($detail($route, str_replace('{ $t', "{ if (\$s = Setup::guard('T', 'things')) { return \$s; } \$t", $byId)), 'code.cp-detail-setup-guard'));
check('middleware on the route is accepted', ! fires($detail("\$guard = GuardSetup::using(Setup::class, 'T', 'things');\n".str_replace("->name", "->middleware(\$guard)->name", $route), $bound), 'code.cp-detail-setup-guard'));
check('middleware on the group is accepted', ! fires($detail("\$guard = GuardSetup::using(Setup::class, 'T', 'things');\nRoute::middleware(\$guard)->group(function () {\n{$route}\n});", $bound), 'code.cp-detail-setup-guard'));
check('a group that has closed no longer covers', fires($detail("Route::middleware(Setup::detailGuard('T', 'things'))->group(function () {\n});\n{$route}", $bound), 'code.cp-detail-setup-guard'));
check('a detail method that reads no database is left alone', ! fires($detail($route, "public function edit(string \$thing) { return \$thing; }"), 'code.cp-detail-setup-guard'));
check('a query one find() helper away is reported', fires($detail($route, "public function edit(int \$thing) { return \$this->find(\$thing); } private function find(int \$id) { return Thing::query()->findOrFail(\$id); }"), 'code.cp-detail-setup-guard'));
check('a find() helper over flat files is left alone', ! fires($detail($route, "public function edit(string \$thing) { return \$this->find(\$thing); } private function find(string \$id) { return \$this->roles[\$id]; }"), 'code.cp-detail-setup-guard'));

// The shapes the first version missed in real addons (review 01.01.2027).
check('use ($guard) on a group is no protection', fires($detail("\$guard = GuardSetup::using(Setup::class, 'T', 'things');\nRoute::prefix('a')->group(function () use (\$guard) {\n{$route}\n});", $bound), 'code.cp-detail-setup-guard'));
check('a guard one helper away is accepted', ! fires($detail($route, "public function edit(int \$thing) { if (\$s = \$this->setup()) { return \$s; } return Thing::query()->findOrFail(\$thing); } private function setup() { return Setup::guard('T', 'things'); }"), 'code.cp-detail-setup-guard'));
check('a controller from a loop variable is followed', fires($detail("foreach (['things' => ThingController::class] as \$path => \$controller) {\nRoute::prefix(\$path)->group(function () use (\$controller) {\nRoute::get('{thing}/edit', [\$controller, 'edit']);\n});\n}", $bound), 'code.cp-detail-setup-guard'));
check('a parameter declared on the group prefix counts', fires($detail("Route::prefix('things/{thing}')->group(function () {\nRoute::get('/', [ThingController::class, 'edit']);\n});", $bound), 'code.cp-detail-setup-guard'));
check('a parameter in an array group prefix counts', fires($detail("Route::group(['prefix' => 'things/{thing}'], function () {\nRoute::get('edit', [ThingController::class, 'edit']);\n});", $bound), 'code.cp-detail-setup-guard'));
check('a loop key is not taken for a guard variable', fires($detail("foreach (['things' => ThingController::class] as \$path => \$controller) {\nRoute::prefix(\$path)->group(function () use (\$controller) {\nRoute::get('{thing}/log', fn () => 1)->middleware(GuardSetup::using(Setup::class, 'T', 'things'));\nRoute::get('{thing}/edit', [\$controller, 'edit']);\n});\n}", $bound), 'code.cp-detail-setup-guard'));
check('a controller from ->controller() is followed',fires($detail("Route::controller(ThingController::class)->group(function () {\nRoute::get('{thing}/edit', 'edit');\n});", $bound), 'code.cp-detail-setup-guard'));
check('a brace inside a string does not end the method', fires($detail($route, "public function edit(int \$thing) { \$x = '}'; return Thing::query()->findOrFail(\$thing); }"), 'code.cp-detail-setup-guard'));
check('a very long method is still read', fires($detail($route, "public function edit(int \$thing) { ".str_repeat("\$a = ['b' => fn () => 1];\n", 2000)."return Thing::query()->findOrFail(\$thing); }"), 'code.cp-detail-setup-guard'));
check('a Users wrapper over the user facade is not a query', ! fires($detail($route, "public function edit(string \$thing) { return Users::find(\$thing); }"), 'code.cp-detail-setup-guard'));
check('a flat-file facade is not a query',! fires($detail($route, "public function edit(string \$thing) { return User::find(\$thing); }"), 'code.cp-detail-setup-guard'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'routes/cp.php' => "<?php\nuse Acme\\Thing\\Http\\Controllers\\Cp\\ThingController;\n{$route}\n",
    'src/Http/Controllers/Cp/ThingController.php' => "<?php\nnamespace Acme\\Thing\\Http\\Controllers\\Cp;\nclass ThingController { use Concerns\\FindsThings; public function edit(int \$thing) { return \$this->findThing(\$thing); } }\n",
    'src/Http/Controllers/Cp/Concerns/FindsThings.php' => "<?php\nnamespace Acme\\Thing\\Http\\Controllers\\Cp\\Concerns;\ntrait FindsThings { private function findThing(int \$id) { return Thing::query()->findOrFail(\$id); } }\n",
]);
check('a query helper in a trait is found', fires($report, 'code.cp-detail-setup-guard'));

// --- code.unescaped-template-variables -------------------------------------
// Shape of statamic-payments/src/Support/AbandonedReminder.php before 02.09.2026:
// the name from the checkout went raw into an HTML mail. Note the e() further up
// the file — escaping elsewhere is exactly what made this easy to miss.

$rawSubstitution = "<?php\nnamespace Acme\\Thing\\Support;\nclass Reminder {\n public function lines(array \$items): string { return implode('', array_map(fn (array \$l) => '<li>'.e(\$l['name']).'</li>', \$items)); }\n public function render(string \$text, array \$flat): string {\n  return (string) preg_replace_callback(\n   '/\\{\\{\\s*([a-zA-Z0-9_.]+)\\s*\\}\\}/',\n   fn (array \$m) => array_key_exists(\$m[1], \$flat) ? \$flat[\$m[1]] : \$m[0],\n   \$text,\n  );\n }\n}\n";

$report = lint($linter, ['composer.json' => $goodComposer, 'src/Support/Reminder.php' => $rawSubstitution]);
check('a raw {{ }} substitution is reported even when the file escapes elsewhere', fires($report, 'code.unescaped-template-variables'));

$escapedSubstitution = str_replace(
    '? $flat[$m[1]] : $m[0]',
    '? e($flat[$m[1]]) : $m[0]',
    $rawSubstitution
);

$report = lint($linter, ['composer.json' => $goodComposer, 'src/Support/Reminder.php' => $escapedSubstitution]);
check('escaping at the substitution itself is accepted', ! fires($report, 'code.unescaped-template-variables'));

$allowlisted = str_replace(
    'class Reminder {',
    "class Reminder {\n private const RAW_VARIABLES = ['body_html'];",
    $rawSubstitution
);

$report = lint($linter, ['composer.json' => $goodComposer, 'src/Support/Reminder.php' => $allowlisted]);
check('a named RAW_VARIABLES allowlist is a decision, not a defect', ! fires($report, 'code.unescaped-template-variables'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Support/Interpolator.php' => "<?php\nnamespace Acme\\Thing\\Support;\nclass Interpolator { public function interpolate(string \$body, array \$variables): string { foreach (\$variables as \$key => \$value) { \$body = str_replace(['{{ '.\$key.' }}', '{{'.\$key.'}}'], \$value, \$body); } return \$body; } }\n",
]);
check('a str_replace loop over supplied variables is reported', fires($report, 'code.unescaped-template-variables'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'src/Engine/TokenResolver.php' => "<?php\nnamespace Acme\\Thing\\Engine;\nclass TokenResolver { public function resolveString(string \$value): string { return (string) preg_replace_callback('/\\{\\{\\s*([\\w.]+)\\s*\\}\\}/', function (\$m) { \$r = \$this->resolveToken(\$m[1]); return is_scalar(\$r) ? (string) \$r : json_encode(\$r); }, \$value); } }\n",
]);
check('a resolver that computes its own values is not a raw-insertion defect', ! fires($report, 'code.unescaped-template-variables'));

// --- ui / §9.1 silent failures ---------------------------------------------
//
// Every rule below was a shipped defect before it was a rule. The negative case
// matters as much as the positive one: the first version of this sweep produced
// more false alarms than findings, which is worse than no tool at all because
// somebody acts on them.

/** A fixture addon whose only CP surface is this Vue template. */
function vue(string $template): array
{
    global $goodComposer;

    return [
        'composer.json' => $goodComposer,
        'resources/js/pages/Thing.vue' => "<template>\n".$template."\n</template>\n",
    ];
}

$report = lint($linter, vue('<Button icon="chart-pie" text="Stats" />'));
check('an icon name outside the set is reported', fires($report, 'ui.icon-name-exists'));

$report = lint($linter, vue('<Button icon="plus" text="Add" />'));
check('a real icon name is accepted', ! fires($report, 'ui.icon-name-exists'));

$report = lint($linter, vue("<Icon\n    name=\"check\"\n/>"));
check('name= on a standalone <Icon> is read too', fires($report, 'ui.icon-name-exists'));

$report = lint($linter, vue('<Button :icon="sort === \'asc\' ? \'arrow-up\' : \'arrow-down\'" />'));
check('a comparison operand is not mistaken for an icon name', ! fires($report, 'ui.icon-name-exists'));

$report = lint($linter, vue('<Listing :url="url"><template #actions><Button text="Edit" /></template></Listing>'));
check('a dead slot inside <Listing> is reported', fires($report, 'ui.listing-slots'));

$report = lint($linter, vue('<Header title="Things"><template #actions><Button text="New" /></template></Header>'));
check('#actions on a Header is correct and stays silent', ! fires($report, 'ui.listing-slots'));

$report = lint($linter, vue('<TabTrigger label="Overview" />'));
check('TabTrigger label= is reported', fires($report, 'ui.unknown-props'));

$report = lint($linter, vue('<TabTrigger name="overview" text="Overview" />'));
check('TabTrigger name/text is accepted', ! fires($report, 'ui.unknown-props'));

$report = lint($linter, vue('<Alert variant="danger" text="Failed" />'));
check('Alert variant="danger" is reported', fires($report, 'ui.unknown-props'));

$report = lint($linter, vue('<Alert :variant="ok ? \'success\' : \'error\'" text="Result" />'));
check('a bound Alert variant naming real values is accepted', ! fires($report, 'ui.unknown-props'));

$report = lint($linter, vue('<CommandPaletteItem text="Save" @click="save" />'));
check('CommandPaletteItem with @click and no action is reported', fires($report, 'ui.unknown-props'));

$emptyPicker = "<script setup>\nconst selected = computed(() => props.modelValue ? String(props.modelValue) : '');\n</script>\n";

$report = lint($linter, ['composer.json' => $goodComposer, 'resources/js/pages/Picker.vue' => $emptyPicker]);
check("a picker bound to '' is reported", fires($report, 'ui.picker-empty-model'));

$report = lint($linter, [
    'composer.json' => $goodComposer,
    'resources/js/pages/Picker.vue' => $emptyPicker."<script>\nconst options = [{ value: '', label: 'No opportunity' }];\n</script>\n",
]);
check("an option list that really carries value: '' is accepted", ! fires($report, 'ui.picker-empty-model'));

$report = lint($linter, vue("<Listing><template #cell-select=\"{ row }\">\n    <Checkbox\n        v-model=\"row.selected\"\n    />\n</template></Listing>"));
check('a Checkbox in a cell without solo is reported', fires($report, 'ui.checkbox-solo'));

$report = lint($linter, vue("<Listing><template #cell-select=\"{ row }\">\n    <Checkbox\n        solo\n        v-model=\"row.selected\"\n    />\n</template></Listing>"));
check('solo two lines below the tag name is found (whole tags, not lines)', ! fires($report, 'ui.checkbox-solo'));

$report = lint($linter, vue('<Checkbox label="Send a copy" v-model="copy" />'));
check('a Checkbox outside a cell keeps its label', ! fires($report, 'ui.checkbox-solo'));

$report = lint($linter, vue('<Badge size="sm" color="default" :text="String(count)" />'));
check('Badge size="sm" without pill is surfaced', fires($report, 'ui.badge-pill'));

$report = lint($linter, vue("<Badge\n    size=\"sm\"\n    color=\"green\"\n    pill\n    text=\"Live\"\n/>"));
check('pill two lines below size="sm" is not a finding', ! fires($report, 'ui.badge-pill'));

$report = lint($linter, vue('<Button variant="danger" text="Delete" />'));
check('Button variant="danger" is reported', fires($report, 'ui.danger-button'));

$report = lint($linter, vue('<Text variant="danger">Could not save.</Text>'));
check('Text variant="danger" is the right way to colour an error', ! fires($report, 'ui.danger-button'));

$report = lint($linter, vue("<Dropdown>\n    <template #trigger>\n        <Button\n            icon=\"dots\"\n            variant=\"ghost\"\n        />\n    </template>\n</Dropdown>"));
check('a hand-built dots trigger is reported', fires($report, 'ui.dropdown-trigger'));

$report = lint($linter, vue("<Panel>\n    <div class=\"px-3 py-2\">Content</div>\n</Panel>"));
check('a padded div straight on a Panel is reported', fires($report, 'ui.panel-body'));

$report = lint($linter, vue("<Panel>\n    <Card>\n        <div class=\"px-3\">Content</div>\n    </Card>\n</Panel>"));
check('Panel > Card > content is accepted', ! fires($report, 'ui.panel-body'));

// --- testing.no-ddl-in-tests ------------------------------------------------

$report = lint($linter, ['tests/GuardTest.php' => "<?php\nit('x', function () {\n    Schema::drop('things');\n});\n"]);
check('Schema::drop in a test is reported', fires($report, 'testing.no-ddl-in-tests'));

$report = lint($linter, ['tests/GuardTest.php' => "<?php\nit('x', function () {\n    Schema::rename('a', 'b');\n});\n"]);
check('Schema::rename in a test is reported', fires($report, 'testing.no-ddl-in-tests'));

$report = lint($linter, ['tests/GuardTest.php' => "<?php\nit('x', function () {\n    // ddl-ok: the migration is the subject\n    Schema::dropIfExists('things');\n});\n"]);
check('a ddl-ok marker silences testing.no-ddl-in-tests', ! fires($report, 'testing.no-ddl-in-tests'));

$report = lint($linter, [
    'tests/Fixtures/released/2026_create.php' => "<?php\nSchema::dropIfExists('things');\n",
    'tests/UpgradeMigrationTest.php' => "<?php\nSchema::dropIfExists('things');\n",
    'tests/GuardTest.php' => "<?php\nit('x', fn () => withUnmigratedDatabase(fn () => 1));\n",
]);
check('fixtures, migration suites and the unmigrated-connection helper are not reported', ! fires($report, 'testing.no-ddl-in-tests'));

// --- robustness ------------------------------------------------------------

$report = lint($linter, []);
check('an empty directory does not crash the linter', $report instanceof Report);

$report = lint($linter, ['composer.json' => 'not json at all {{{']);
check('malformed composer.json does not crash the linter', $report instanceof Report);

// --- output ----------------------------------------------------------------

echo sprintf("%d passed, %d failed\n", $passed, count($failed));

foreach ($failed as $label) {
    echo "  FAIL  {$label}\n";
}

exit($failed === [] ? 0 : 1);
