<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\DemoUser;
use App\Support\Demo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExamplePagesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public static function steps(): array
    {
        $manifest = json_decode((string) file_get_contents(__DIR__.'/../../surveyjs-integration.json'), true);

        return collect($manifest['steps'])->mapWithKeys(fn ($step) => [$step['slug'] => [$step['slug']]])->all();
    }

    public function test_the_catalog_lists_every_step(): void
    {
        $response = $this->get('/')->assertOk();

        foreach (Demo::manifest()['steps'] as $step) {
            $response->assertSee($step['title'])->assertSee('/examples/'.$step['slug'], false);
        }
    }

    public function test_the_catalog_hero_links_to_the_repository_and_every_section(): void
    {
        $response = $this->withoutVite()->get('/')->assertOk()
            ->assertSee('href="'.config('surveyjs.github').'" target="_blank">', false)
            ->assertSee('View on GitHub')
            ->assertDontSee('View examples')
            ->assertDontSee('SURVEYJS_LICENSE_KEY');

        $html = (string) $response->getContent();
        preg_match_all('~<a [^>]*href="#([^"]+)"~', $html, $links);

        $this->assertSame(
            ['run-forms', 'work-with-records', 'analyze-results-with-dashboard', 'edit-forms-in-survey-creator', 'run-server-side-workflows'],
            $links[1],
        );
        foreach ($links[1] as $id) {
            $this->assertStringContainsString('<section id="'.$id.'"', $html);
        }
    }

    public function test_every_catalog_card_shows_its_licence_and_no_step_number(): void
    {
        $html = (string) $this->withoutVite()->get('/')->assertOk()->getContent();
        preg_match_all('~<article.*?</article>~s', $html, $cards);
        $steps = Demo::manifest()['steps'];

        $this->assertCount(count($steps), $cards[0]);

        foreach ($cards[0] as $card) {
            $this->assertMatchesRegularExpression('~>(MIT|Commercial)</span>~', $card);
            $this->assertDoesNotMatchRegularExpression('~>\d(\.\d)?</span>~', $card);
        }
        $this->assertSame(
            collect($steps)->filter(fn ($step) => str_contains($step['licence'], 'needs an AI provider'))->count(),
            substr_count($html, '>AI Provider Required</span>'),
        );
        // The licence moved from the section headers to the cards
        $this->assertSame(count($steps), preg_match_all('~>(MIT|Commercial)</span>~', $html));
    }

    #[DataProvider('steps')]
    public function test_every_step_page_renders_and_loads_its_client_module(string $slug): void
    {
        $manifestPath = public_path('build/manifest.json');
        if (! is_file($manifestPath)) {
            $this->markTestSkipped('Run `npm run build` first: the page loads its module through Vite.');
        }
        $client = Demo::step($slug)['files']['client'];
        $built = json_decode((string) file_get_contents($manifestPath), true)[$client]['file'] ?? null;

        $this->assertNotNull($built, "{$client} is not a Vite entry point");
        $this->get("/examples/{$slug}")
            ->assertOk()
            ->assertSee('/build/'.$built, false)
            ->assertSee(str_replace('"', '\\'.'u0022', '"slug":"'.$slug.'"'), false)   // window.SURVEYJS_PAGE, escaped by Js::from()
            ->assertSee("sjs:{$slug}.", false);   // the code panel shows the step's regions
    }

    #[DataProvider('steps')]
    public function test_every_step_page_goes_by_its_title_alone(string $slug): void
    {
        $title = e(Demo::step($slug)['title']);
        $html = $this->withoutVite()->get("/examples/{$slug}")->assertOk()->getContent();

        $this->assertStringContainsString("<title>{$title} · SurveyJS + Laravel</title>", $html);
        $this->assertMatchesRegularExpression('~<h1[^>]*>'.preg_quote($title, '~').'</h1>~', $html);
        $this->assertDoesNotMatchRegularExpression(
            '~(?<![\w.])[1-4]\.[1-8](?![\w.])~',
            strip_tags($this->between($html, 'id="panel-description"', 'id="panel-requests"')),
        );
    }

    public function test_links_follow_the_scheme_of_a_tls_proxy(): void
    {
        $http = url('/examples/');   // http://<APP_URL host>/examples

        $this->withoutVite()->get('/', ['X-Forwarded-Proto' => 'https'])
            ->assertOk()
            ->assertSee('href="'.preg_replace('~^http:~', 'https:', $http), false)
            ->assertDontSee('href="'.$http, false);
    }

    public function test_an_unknown_step_is_not_found(): void
    {
        $this->get('/examples/nothing-here')->assertNotFound();
    }

    #[DataProvider('steps')]
    public function test_the_demo_user_switch_is_only_on_pages_that_demonstrate_user_context(string $slug): void
    {
        $response = $this->withoutVite()->get("/examples/{$slug}")->assertOk();

        if (array_key_exists($slug, DemoUser::PAGES)) {
            $response->assertSee('id="demo-user"', false);
        } else {
            $response->assertDontSee('id="demo-user"', false);
        }
    }

    #[DataProvider('steps')]
    public function test_code_sections_have_their_default_states_and_definitions_match_the_source_files(string $slug): void
    {
        $html = $this->withoutVite()->get('/examples/'.$slug)->assertOk()->getContent();
        $document = new \DOMDocument;
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);
        $sections = $xpath->query('//*[@id="panel-code"]//details[@data-definition-code]');
        $paths = collect(Demo::step($slug)['files'])->filter(fn ($path, $key) => str_starts_with($key, 'definition'))->values();

        $this->assertCount($paths->count(), $sections);
        foreach ($paths as $index => $path) {
            $section = $sections->item($index);
            $this->assertFalse($section->hasAttribute('open'));
            $this->assertSame(trim(file_get_contents(base_path($path))), $section->getElementsByTagName('code')->item(1)->textContent);
            $this->assertStringContainsString($path, $section->getElementsByTagName('summary')->item(0)->textContent);
            $links = $section->getElementsByTagName('a');
            $this->assertCount(1, $links);
            $this->assertSame(config('surveyjs.github').'/blob/'.Demo::manifest()['branch'].'/'.$path, $links->item(0)->getAttribute('href'));
            $this->assertSame('View on GitHub', $links->item(0)->textContent);
        }
        $this->assertCount(0, $xpath->query('//*[@id="panel-code"]//a[contains(@href, "/shared/definitions/") and not(ancestor::details[@data-definition-code])]'));
        $codeSections = $xpath->query('//*[@id="panel-code"]//details[@data-code-section]');
        $this->assertCount(count(Demo::step($slug)['regions']), $codeSections);
        foreach ($codeSections as $section) {
            $this->assertTrue($section->hasAttribute('open'));
            $this->assertCount(1, $section->getElementsByTagName('summary'));
            $this->assertCount(1, $section->getElementsByTagName('pre'));
            $this->assertCount(1, $section->getElementsByTagName('a'));
        }
    }

    #[DataProvider('steps')]
    public function test_every_step_page_links_to_its_docs_section_once(string $slug): void
    {
        $docs = Demo::docsUrl(Demo::step($slug));
        $html = $this->withoutVite()->get("/examples/{$slug}")->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'href="'.e($docs).'"'), "{$slug} links to {$docs} once");
        $this->assertSame(1, substr_count($html, 'href="'.e(config('surveyjs.docs'))), "{$slug} has no other docs link");
    }

    #[DataProvider('steps')]
    public function test_every_step_page_has_the_side_panel_and_the_main_tabs(string $slug): void
    {
        $html = $this->withoutVite()->get("/examples/{$slug}")->assertOk()->getContent();

        $this->assertMatchesRegularExpression('~<aside id="side-panel"~', $html);
        $this->assertMatchesRegularExpression('~<button type="button" id="panel-toggle" aria-controls="side-panel" aria-expanded="true"~', $html);
        $this->assertStringContainsString('id="panel-close"', $html);
        $this->assertStringContainsString('id="panel-tabs" role="tablist" aria-label="Description, requests and stored data"', $html);
        foreach (['description', 'requests', 'stored'] as $tab) {
            $this->assertMatchesRegularExpression('~<button type="button" role="tab" id="panel-tab-'.$tab.'"[^>]*aria-controls="panel-'.$tab.'"~', $html);
            $this->assertMatchesRegularExpression('~id="panel-'.$tab.'" role="tabpanel" aria-labelledby="panel-tab-'.$tab.'"~', $html);
        }
        $this->assertStringContainsString('id="page-tabs" role="tablist" aria-label="Step views"', $html);
        foreach (['demo', 'code'] as $tab) {
            $this->assertMatchesRegularExpression('~<button type="button" role="tab" id="tab-'.$tab.'"[^>]*aria-controls="panel-'.$tab.'"~', $html);
            $this->assertMatchesRegularExpression('~<div id="panel-'.$tab.'" role="tabpanel" aria-labelledby="tab-'.$tab.'"~', $html);
        }
        foreach (['id="requests"', 'id="stored"', 'id="notes"', 'id="hood"', '<template id="request-row">', '<template id="stored-section">', '<template id="note">'] as $kept) {
            $this->assertStringContainsString($kept, $html, "{$slug} has no {$kept}");
        }
        $this->assertStringContainsString('id="hood"', $this->between($html, '<aside id="side-panel"', '</aside>'));
        foreach (['id="live-links"', 'id="live-more"', 'data-live=', 'id="panel-hood"', 'id="hood-badge"', '>Endpoint<', '>Endpoints<', '>Files<', 'Under the hood',
            'data-request', 'data-stored', 'data-dock-open', 'id="dock"', 'dock.js'] as $gone) {
            $this->assertStringNotContainsString($gone, $html, "{$slug} still has {$gone}");
        }
    }

    #[DataProvider('steps')]
    public function test_description_holds_try_this_and_demo_holds_the_component(string $slug): void
    {
        $html = $this->withoutVite()->get("/examples/{$slug}")->assertOk()->getContent();
        $panel = $this->between($html, '<aside id="side-panel"', '</aside>');
        $description = $this->between($panel, 'id="panel-description"', 'id="panel-requests"');
        $requests = $this->between($panel, 'id="panel-requests"', 'id="panel-stored"');
        $demo = $this->between($html, 'id="panel-demo"', 'id="panel-code"');

        $this->assertStringContainsString('id="component"', $demo);
        $this->assertStringNotContainsString('id="try"', $demo);
        $this->assertStringNotContainsString('id="notes"', $demo);
        $this->assertStringContainsString('id="try"', $description);
        $this->assertStringContainsString('<li', $this->between($description, 'id="try"', '</ol>'));
        $this->assertStringNotContainsString('data-open-tab="demo"', $description);   // the demo is beside the panel
        $this->assertStringContainsString('id="notes"', $requests);
        $this->assertStringContainsString('id="readouts"', $requests);

        // "Try this" names controls; it holds none
        $try = $this->between($description, 'id="try"', '</ol>');
        $this->assertDoesNotMatchRegularExpression('~<(button|input|select)\b|data-invite-link~', $try, "{$slug}: a control in Try this");
    }

    public static function boundIds(): array
    {
        return [
            'save-response' => ['save-response', ['start-over']],
            'load-definition-variables-data' => ['load-definition-variables-data', ['start-over']],
            'resume-progress' => ['resume-progress', ['reload', 'start-over']],
            'store-files' => ['store-files', ['start-over']],
            'choices-from-web' => ['choices-from-web', ['start-over']],
            'async-functions' => ['async-functions', ['start-over']],
            'relational-storage' => ['relational-storage', ['start-over']],
            'records-load' => ['records-load', ['retry-load']],
            'records-query' => ['records-query', ['retry-load']],
            'records-edit' => ['records-edit', ['retry-load', 'fail-next-write', 'start-over']],
            'validate-response' => ['validate-response', ['start-over']],
            'extract-from-paper' => ['extract-from-paper', ['sample-scan', 'own-scan', 'start-over']],
            'creator-load-save' => ['creator-load-save', ['demo-user']],
            'variable-presets' => ['variable-presets', ['retry-load', 'retry-presets', 'creator-error']],
        ];
    }

    #[DataProvider('boundIds')]
    public function test_the_ids_the_step_scripts_bind_are_in_the_action_row(string $slug, array $ids): void
    {
        $html = $this->withoutVite()->get("/examples/{$slug}")->assertOk()->getContent();
        $actions = $this->between($html, 'id="actions"', 'id="component"');

        foreach ($ids as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $actions, "{$slug}: #{$id} is not in the action row");
        }
    }

    /** Every Form Library example has Start over except fill-together. */
    private const START_OVER = ['save-response', 'load-definition-variables-data', 'resume-progress', 'store-files', 'choices-from-web',
        'async-functions', 'relational-storage', 'records-edit', 'validate-response', 'extract-from-paper'];

    #[DataProvider('steps')]
    public function test_start_over_is_on_every_form_library_page_that_changes_data(string $slug): void
    {
        $client = (string) file_get_contents(base_path(Demo::step($slug)['files']['client']));
        $html = $this->withoutVite()->get("/examples/{$slug}")->assertOk()->getContent();

        if (in_array($slug, self::START_OVER, true)) {
            $this->assertStringContainsString('id="start-over"', $this->between($html, 'id="actions"', 'id="component"'));
            $this->assertStringContainsString('getElementById("start-over")', $client, "{$slug}: the step script doesn't bind #start-over");
        } else {
            $this->assertStringNotContainsString('id="start-over"', $html);
        }
    }

    public function test_the_read_outs_stay_where_they_belong(): void
    {
        $page = fn (string $slug) => $this->withoutVite()->get("/examples/{$slug}")->assertOk()->getContent();

        $this->assertStringContainsString('data-show="saved"', $this->between($page('resume-progress'), 'id="actions"', 'id="component"'));
        $this->assertStringContainsString('data-show="sizes"', $this->between($page('store-files'), 'id="component"', 'id="panel-code"'));
        $this->assertStringContainsString('data-show="extract-status"', $this->between($page('extract-from-paper'), 'id="actions"', 'id="component"'));
        foreach (['fill-together', 'edit-together'] as $slug) {
            $actions = $this->between($page($slug), 'id="actions"', 'id="component"');
            if ($slug === 'edit-together') {
                $this->assertStringContainsString('id="shared-form"', $actions);
                $this->assertStringNotContainsString('data-copy-invite', $actions);
                $this->assertStringNotContainsString('id="invite-link"', $actions);
            }
            $this->assertMatchesRegularExpression('~<a data-invite-link target="_blank"~', $actions);
        }
        $this->assertStringNotContainsString('data-show="posted"', $page('save-response'));
    }

    public function test_the_request_row_template_has_the_body_slots(): void
    {
        $template = $this->between($this->withoutVite()->get('/examples/save-response')->getContent(), '<template id="request-row">', '</template>');

        foreach (['method', 'url', 'status', 'time', 'headers', 'request-body', 'response-body'] as $slot) {
            $this->assertStringContainsString('data-field="'.$slot.'"', $template);
        }
        $this->assertStringContainsString('data-row-toggle aria-expanded="false"', $template);
    }

    /** The step scripts clone these rows and fill them by data-field: the classes stay in the views. */
    public static function rowTemplates(): array
    {
        return [
            'relational-storage' => ['relational-storage', 'mapping-row', ['question', 'value-name', 'column']],
            'lint-definition' => ['lint-definition', 'lint-finding', ['severity', 'rule', 'location', 'message']],
        ];
    }

    #[DataProvider('rowTemplates')]
    public function test_the_step_row_templates_have_their_slots(string $slug, string $id, array $fields): void
    {
        $template = $this->between($this->withoutVite()->get("/examples/{$slug}")->assertOk()->getContent(), "<template id=\"{$id}\">", '</template>');

        preg_match_all('~<td data-field="([^"]+)" class="[^"]+"></td>~', $template, $cells);
        $this->assertSame($fields, $cells[1]);
    }

    public function test_shared_scripts_set_no_css_classes(): void
    {
        $files = glob(base_path('shared/{client,ui}/*.js'), GLOB_BRACE);
        $this->assertNotEmpty($files);
        $offending = array_values(array_filter($files, fn (string $file) => preg_match('~\.className\b|\.classList\b~', (string) file_get_contents($file))));

        $this->assertSame([], array_map('basename', $offending), 'Shared scripts must clone the templates the page provides');
    }

    public static function sharedUiFiles(): array
    {
        return [
            'page-tabs.js' => ['ui/page-tabs.js', 'text/javascript; charset=utf-8'],
            'code-highlight.js' => ['ui/code-highlight.js', 'text/javascript; charset=utf-8'],
            'theme.css' => ['ui/theme.css', 'text/css; charset=utf-8'],
            'survey-overrides.css' => ['ui/survey-overrides.css', 'text/css; charset=utf-8'],
            'fonts.css' => ['ui/fonts.css', 'text/css; charset=utf-8'],
            'a font' => ['ui/fonts/lato/LatoLatin-Regular.woff2', 'font/woff2'],
            'an image' => ['ui/images/logo-small.svg', 'image/svg+xml'],
        ];
    }

    #[DataProvider('sharedUiFiles')]
    public function test_shared_ui_is_served_for_the_import_map_platforms(string $path, string $type): void
    {
        $this->get("/shared/{$path}")->assertOk()->assertHeader('Content-Type', $type);
    }

    public function test_only_the_four_shared_folders_are_served(): void
    {
        foreach (['seed/forms.json', 'contract-tests/run.mjs', 'CONTRACT', '../.env', 'ui/../../.env', 'ui/missing.css'] as $path) {
            $this->get("/shared/{$path}")->assertNotFound();
        }
    }

    public function test_fonts_css_points_at_the_four_lato_files(): void
    {
        preg_match_all('~url\("([^"]+)"\)~', (string) file_get_contents(base_path('shared/ui/fonts.css')), $urls);
        $this->assertCount(4, $urls[1]);
        foreach ($urls[1] as $url) {
            $this->get("/shared/ui/{$url}")->assertOk()->assertHeader('Content-Type', 'font/woff2');
        }
    }

    public function test_the_pages_load_the_site_images_from_shared_ui(): void
    {
        $catalog = $this->withoutVite()->get('/')->assertOk()->getContent();
        preg_match_all('~<img src="([^"]+\.svg)"~', $catalog, $images);
        $this->assertNotEmpty($images[1]);
        foreach (array_unique(array_map(fn (string $url) => parse_url($url, PHP_URL_PATH), $images[1])) as $image) {
            $this->assertStringStartsWith('/shared/ui/images/', $image);
            $this->get($image)->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        }
    }

    private function between(string $html, string $from, string $to): string
    {
        $start = strpos($html, $from);
        $this->assertNotFalse($start, "{$from} not found");
        $end = strpos($html, $to, $start + strlen($from));
        $this->assertNotFalse($end, "{$to} not found after {$from}");

        return substr($html, $start, $end - $start);
    }

    #[DataProvider('steps')]
    public function test_the_stored_panel_answers_for_every_step(string $slug): void
    {
        $this->getJson("/demo/stored/{$slug}")->assertOk();
    }
}
