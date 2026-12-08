<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\Demo;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The server regions call App\Integration for the plumbing, but they keep the comments about the
 * pitfalls that corrupt SurveyJS data, because the docs and the step pages show only the regions.
 */
class DisplayedRegionsTest extends TestCase
{
    private const RAW_BODY = 'Decode the raw body so that empty JSON objects stay objects';

    private const DECODE = 'json_decode($request->getContent(), flags: JSON_THROW_ON_ERROR)';

    /** region => [file, the texts it must contain] */
    public static function pitfalls(): array
    {
        return [
            'save-response.server' => ['routes/examples/save-response.php', [self::RAW_BODY, self::DECODE]],
            'load-definition-variables-data.server' => ['routes/examples/load-definition-variables-data.php', ['Return an empty JSON object when there are no saved answers', 'new stdClass']],
            'resume-progress.server' => ['routes/examples/resume-progress.php', [self::RAW_BODY, self::DECODE]],
            'store-files.server' => ['routes/examples/store-files.php', ['Use a generated storage key and keep the original filename as metadata']],
            'store-files.download' => ['routes/examples/store-files.php', ['Use the same status for missing and inaccessible files to conceal their existence', '404', 'nosniff', 'sandbox']],
            'relational-storage.server' => ['routes/examples/relational-storage.php', [self::RAW_BODY, self::DECODE]],
            'dashboard.server' => ['routes/examples/dashboard.php', ['Reuse the stored JSON text when returning answers alone']],
            'creator-load-save.server' => ['routes/examples/creator-load-save.php', [self::RAW_BODY, self::DECODE]],
            'variable-presets.server' => ['routes/examples/variable-presets.php', [self::RAW_BODY, self::DECODE]],
            'validate-response.server' => ['routes/examples/validate-response.php', [self::RAW_BODY, self::DECODE, 'An empty JSON object is the validator\'s success result']],
            'lint-definition.server' => ['routes/examples/lint-definition.php', [self::RAW_BODY, self::DECODE]],
        ];
    }

    #[DataProvider('pitfalls')]
    public function test_the_region_keeps_its_pitfall_comments(string $file, array $texts): void
    {
        $id = $this->dataName();
        $region = Demo::regionsIn($file)[$id] ?? null;

        $this->assertNotNull($region, "sjs:{$id} is missing from {$file}");
        foreach ($texts as $text) {
            $this->assertStringContainsString($text, $region['code'], "sjs:{$id} lost: {$text}");
        }
    }
}
