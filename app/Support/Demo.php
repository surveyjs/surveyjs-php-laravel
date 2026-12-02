<?php

declare(strict_types=1);

namespace App\Support;

use App\Http\Middleware\DemoUser;
use App\Integration\Orders;
use App\Relay\RoomKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Demo only: what the step pages show around the form. The manifest, the code panel's regions
 * and the "What the server stored" panel. Nothing here is part of an integration.
 */
final class Demo
{
    /** The app title, where "SurveyJS" is already beside it: the catalog's browser title and the step pages' header */
    public const TITLE = 'PHP Backend Integration with Laravel';

    /** The catalog header, next to the logo */
    public const HEADER = 'Step-by-Step PHP Backend Integration with Laravel';

    private static ?array $manifest = null;

    public static function manifest(): array
    {
        return self::$manifest ??= json_decode((string) file_get_contents(base_path('surveyjs-integration.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /** The manifest's step with this slug */
    public static function step(string $slug): ?array
    {
        return collect(self::manifest()['steps'])->firstWhere('slug', $slug);
    }

    /** The Server Integration docs (config surveyjs.docs), at the step's anchor when a step is given. */
    public static function docsUrl(?array $step = null): string
    {
        return config('surveyjs.docs').($step === null ? '' : '#'.$step['anchor']);
    }

    /** window.SURVEYJS_PAGE: what shared/client/host.js and the step modules read. */
    public static function pageConfig(array $step): array
    {
        $user = Auth::user();
        $definitions = collect($step['files'])
            ->filter(fn (string $path, string $key) => str_starts_with($key, 'definition'))
            ->map(fn (string $path) => json_decode((string) file_get_contents(base_path($path)), flags: JSON_THROW_ON_ERROR));

        if ($step['slug'] === 'extract-from-paper') {
            $definitions['definition'] = json_decode(
                DB::table('forms')->where('key', 'work-order')->value('json') ?? abort(404, 'Unknown work order form'),
                flags: JSON_THROW_ON_ERROR,
            );
        }

        return [
            'slug' => $step['slug'],
            'version' => self::manifest()['surveyjsVersion'],
            'licenseKey' => config('surveyjs.license_key'),
            'demoUser' => DemoUser::key(),
            'user' => $user ? [
                'key' => DemoUser::key(),
                'name' => $user->name,
                'plan' => $user->plan,
                'isEditor' => $user->is_editor,
            ] : null,
            'relay' => [
                'fill' => ['url' => config('surveyjs.relay.fill_url'), 'port' => config('surveyjs.relay.fill_port')],
                'edit' => ['url' => config('surveyjs.relay.edit_url'), 'port' => config('surveyjs.relay.edit_port')],
            ],
            'demoMode' => config('surveyjs.demo_mode'),
            'sandboxId' => request()->attributes->get('demo_sid'),
            'switches' => [
                'validateResponses' => config('surveyjs.validate_responses'),
                'lintDefinitions' => config('surveyjs.lint_definitions'),
            ],
            ...$definitions->all(),
        ];
    }

    /**
     * Find every `#region sjs:<id>` in a file.
     *
     * @return array<string, array{start: int, end: int, code: string}> start/end are 1-based lines of the code inside the markers
     */
    public static function regionsIn(string $path): array
    {
        $lines = preg_split('/\R/', (string) file_get_contents(base_path($path)));
        $regions = [];
        $open = null;

        foreach ($lines as $i => $line) {
            if (preg_match('~^\s*//\s*#region\s+sjs:(\S+)~', $line, $m)) {
                $open = ['id' => $m[1], 'from' => $i + 1];
            } elseif ($open && preg_match('~^\s*//\s*#endregion~', $line)) {
                $body = array_slice($lines, $open['from'], $i - $open['from']);
                $regions[$open['id']][] = ['start' => $open['from'] + 1, 'end' => $i, 'code' => self::dedent($body)];
                $open = null;
            }
        }

        return array_map(fn (array $found) => count($found) === 1 ? $found[0] : ['duplicate' => count($found)] + $found[0], $regions);
    }

    /** The JSON definitions displayed in collapsible sections in the Code tab. */
    public static function codeDefinitions(array $step): array
    {
        return collect($step['files'])
            ->filter(fn (string $path, string $key) => str_starts_with($key, 'definition'))
            ->map(fn (string $path) => [
                'path' => $path,
                'code' => trim((string) file_get_contents(base_path($path))),
                'url' => sprintf('%s/blob/%s/%s', config('surveyjs.github'), self::manifest()['branch'], $path),
            ])
            ->values()->all();
    }

    /** The regions a step lists in the manifest, ready for the code panel. */
    public static function codePanel(array $step): array
    {
        $panel = [];
        foreach ($step['files'] as $source => $path) {
            if (($source !== 'client' && ! str_starts_with($source, 'server')) || ! is_file(base_path($path))) {
                continue;
            }
            $role = $source === 'client' ? 'client' : 'server';
            foreach (self::regionsIn($path) as $id => $region) {
                if (in_array($id, $step['regions'], true)) {
                    $panel[] = [
                        'id' => $id,
                        'role' => $role,
                        'path' => $path,
                        'language' => str_ends_with($path, '.php') ? 'php' : 'javascript',
                        'code' => $region['code'],
                        'url' => sprintf('%s/blob/%s/%s#L%d-L%d', config('surveyjs.github'), self::manifest()['branch'], $path, $region['start'], $region['end']),
                        'run' => $role === 'server' ? self::runCommand($step) : null,
                    ];
                }
            }
        }

        return $panel;
    }

    /**
     * Fill Forms Together and Edit Forms Together: how to start the step's relay. The manifest's files.command is the command's
     * file; its artisan name comes from that class's $signature (relay:fill → surveyjs.relay.fill_port).
     *
     * @return array{command: string, port: int}|null
     */
    private static function runCommand(array $step): ?array
    {
        $path = $step['files']['command'] ?? null;
        if ($path === null) {
            return null;
        }
        $class = 'App\\'.str_replace('/', '\\', substr($path, strlen('app/'), -strlen('.php')));
        $name = preg_split('/\s+/', trim((string) (new \ReflectionClass($class))->getDefaultProperties()['signature']))[0];

        return ['command' => "php artisan {$name}", 'port' => (int) config('surveyjs.relay.'.Str::after($name, ':').'_port')];
    }

    private static function dedent(array $lines): string
    {
        $indent = min(array_map(
            fn (string $line) => strlen($line) - strlen(ltrim($line)),
            array_filter($lines, fn (string $line) => trim($line) !== '') ?: ['']
        ));

        return implode("\n", array_map(fn (string $line) => substr($line, $indent), $lines));
    }

    /**
     * GET /demo/stored/{slug}: a fixed, whitelisted read per step. Never arbitrary SQL.
     */
    public static function stored(string $slug, Request $request): ?array
    {
        $id = filter_var($request->query('id'), FILTER_VALIDATE_INT) ?: null;

        return match ($slug) {
            'save-response' => ['responses' => self::responses($id ? null : 'contact', $id)],
            'load-definition-variables-data' => ['responses' => self::responses('claim', $id, customerEmail: $id ? null : (Auth::user()?->email ?? ''))],
            'resume-progress' => [
                'progress' => self::documents('progress', Auth::id().':'.$request->query('key', 'onboarding')),
                'responses' => self::responses('onboarding', $id),
            ],
            'store-files' => [
                'responses' => self::responses('expenses', $id, 3),
                'files' => DB::table('files')->orderByDesc('rowid')->limit(10)->get(['id', 'name', 'type']),
            ],
            'choices-from-web' => [
                'responses' => self::responses('visit', $id, 3),
                'offices' => DB::table('offices')->orderBy('region')->orderBy('name')->get(),
                'countries cache' => Cache::has('countries') ? 'cached for 24 hours' : 'empty: the next request fetches restcountries.com',
            ],
            'async-functions' => [
                'customers' => DB::table('customers')->pluck('email'),
                'shipping_rates' => DB::table('shipping_rates')->orderBy('postcode_prefix')->get(),
            ],
            'relational-storage' => self::claims($id),
            'records-load', 'records-query' => ['orders' => DB::table('orders')->count().' rows'],
            'records-edit' => self::changedOrders(),
            'fill-together' => [
                'relay room' => self::relaySnapshot($request, 'fill'),
                'responses' => self::responses('job-sheet', $id, 3),
            ],
            'dashboard' => [
                'responses' => DB::table('responses')->where('form_id', 'feedback')->count(),
            ],
            'creator-load-save' => ['forms' => self::documents('forms', $request->query('key', 'support'))],
            'ai-translation' => ['forms' => self::documents('forms', 'support-translations')],
            'creator-uploads' => [
                'forms' => self::documents('forms', 'support-assets'),
                'files' => DB::table('files')->orderByDesc('rowid')->limit(5)->get(['id', 'name', 'type']),
            ],
            'variable-presets' => ['variable_presets' => self::documents('variable_presets', $request->query('key', 'support'))],
            'edit-together' => [
                'relay room' => self::relaySnapshot($request, 'edit'),
                'forms' => self::documents('forms', $request->query('key', 'support-team')),
            ],
            'validate-response' => ['responses' => self::responses('claim', $id)],
            'lint-definition' => ['forms' => self::documents('forms', 'support-lint')],
            'server-pdf' => ['responses' => self::responses('claim', $id, 10)],
            'extract-from-paper' => ['row counts' => self::rowCounts(), 'responses' => self::responses('work-order', $id, 3)],
            default => null,
        };
    }

    /** Saved forms owned by the collaborative editing demo, separate from other examples. */
    public static function collaborativeForms(): array
    {
        return DB::table('forms')->where(fn ($query) => $query->whereLike('key', '%-team')->orWhereLike('key', 'team-%'))
            ->orderBy('key')->get(['key', 'json'])->mapWithKeys(function ($row) {
                $title = json_decode($row->json)->title ?? null;
                $label = is_string($title) ? $title : ($title->default ?? 'Untitled form');

                return [$row->key => $label ?: 'Untitled form'];
            })->all();
    }

    /** Stored responses to pick from on a step page: [id => "#id · label"]. */
    public static function records(string $formId, string $labelKey, int $limit = 10, ?string $customerEmail = null): array
    {
        return DB::table('responses')->where('form_id', $formId)
            ->when($customerEmail !== null, fn ($q) => $q->where('data->customer_email', $customerEmail))
            ->orderBy('id')->limit($limit)->get(['id', 'data'])
            ->mapWithKeys(fn ($row) => [$row->id => "#{$row->id} · ".(json_decode($row->data)->{$labelKey} ?? '')])
            ->all();
    }

    private static function responses(?string $formId, ?int $id, int $limit = 5, ?string $customerEmail = null): array
    {
        return DB::table('responses')
            ->when($formId, fn ($q) => $q->where('form_id', $formId))
            ->when($id, fn ($q) => $q->where('id', $id))
            ->when($customerEmail !== null, fn ($q) => $q->where('data->customer_email', $customerEmail))
            ->orderByDesc('id')->limit($limit)
            ->get()
            ->map(fn ($row) => ['data' => json_decode($row->data)] + (array) $row)
            ->all();
    }

    private static function documents(string $table, mixed $key): ?object
    {
        $json = is_string($key) ? DB::table($table)->where('key', $key)->value('json') : null;

        return $json === null ? null : (object) ['key' => $key, 'json' => json_decode($json)];
    }

    private static function claims(?int $id, int $limit = 3): array
    {
        $rows = DB::table('claims')->join('responses', 'responses.id', '=', 'claims.response_id')
            ->when($id, fn ($q) => $q->where('responses.id', $id))
            ->orderByDesc('claims.id')->limit($limit)
            ->get(['claims.id as claim_id', 'claims.response_id', 'claims.customer_email', 'claims.amount',
                'responses.form_id', 'responses.definition_version', 'responses.created_at', 'responses.data']);

        return [
            'claims' => $rows->map(fn ($row) => array_diff_key((array) $row, ['form_id' => 1, 'definition_version' => 1, 'created_at' => 1, 'data' => 1]))->all(),
            'responses' => $rows->map(fn ($row) => [
                'id' => $row->response_id,
                'form_id' => $row->form_id,
                'definition_version' => $row->definition_version,
                'created_at' => $row->created_at,
                'data' => json_decode($row->data),
            ])->all(),
        ];
    }

    /** records-edit: the orders that differ from shared/seed/orders.json, which Start over puts back. */
    private static function changedOrders(): array
    {
        $seed = collect(json_decode((string) file_get_contents(base_path('shared/seed/orders.json')), true, flags: JSON_THROW_ON_ERROR))->keyBy('id');
        $rows = DB::table('orders')->orderBy('id')->get()->map(Orders::record(...))->keyBy('id');
        $changed = $rows->intersectByKeys($seed)
            ->map(fn (array $row, int $id) => ['changed' => array_keys(array_diff_assoc($row, $seed[$id]))] + $row)
            ->filter(fn (array $row) => $row['changed'] !== []);

        return [
            'orders' => $rows->count().' rows',
            'added' => $rows->diffKeys($seed)->values(),
            'changed' => $changed->values(),
            'removed' => $seed->diffKeys($rows)->keys(),
        ];
    }

    private static function relaySnapshot(Request $request, string $relay): mixed
    {
        $id = (string) $request->query('room', '');
        if (! preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id)) {
            return null;
        }
        if (! config('surveyjs.demo_mode')) {
            return 'The relay writes room snapshots in demo mode only (DEMO_MODE=true)';
        }
        $path = RoomKey::snapshotPath(RoomKey::for($request->attributes->get('demo_sid'), $id), $relay);

        return is_file($path) ? json_decode((string) file_get_contents($path)) : 'No room data';
    }

    private static function rowCounts(): array
    {
        $counts = [];
        foreach (['forms', 'responses', 'progress', 'files', 'claims', 'variable_presets'] as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }
}
