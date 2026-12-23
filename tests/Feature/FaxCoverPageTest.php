<?php

namespace Tests\Feature;

use App\Services\FaxSendService;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FaxCoverPageTest extends TestCase
{
    private string $directory;
    private Dompdf $renderer;
    private array $pages = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/fax-cover-'.Str::uuid();
        File::makeDirectory($this->directory);
        config([
            'dompdf.options.font_dir' => $this->directory.'/fonts',
            'dompdf.options.font_cache' => $this->directory.'/fonts',
        ]);
        $pdf = app('dompdf.wrapper');
        $this->app->instance('dompdf.wrapper', $pdf);
        $this->renderer = $pdf->getDomPDF();
        // Dompdf releases the page nodes after drawing them.
        $this->renderer->setCallbacks([[
            'event' => 'begin_page_render',
            'f' => function ($frame) {
                $this->pages[] = $frame->get_node()->textContent;
            },
        ]]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    public static function pageSizes(): array
    {
        return [
            'letter' => [[], 612, 792],
            'legal' => [['page_width' => 8.5, 'page_height' => 14], 612, 1008],
            'a4' => [['page_width' => 8.3, 'page_height' => 11.7], 597.6, 842.4],
        ];
    }

    #[DataProvider('pageSizes')]
    public function test_cover_uses_fax_dimensions_and_treats_incoming_text_as_plain_text(array $size, float $width, float $height): void
    {
        $path = $this->directory.'/cover.pdf';
        $payload = [
            'fax_header' => 'Sales & Support',
            'fax_destination' => '+12025550147',
            'fax_caller_id_number' => '+12025550128',
            'body' => "Résumé\n<img src=\"https://example.invalid/image\">",
            'fax_footer' => str_repeat('For the intended recipient only. ', 21),
        ];
        (new FaxSendService())->generateFaxCoverPage($size + $payload + ['from' => 'sender@example.org'], $path);

        $this->assertStringStartsWith('%PDF-', File::get($path));
        $this->assertEqualsWithDelta($width, $this->renderer->getCanvas()->get_width(), 0.01);
        $this->assertEqualsWithDelta($height, $this->renderer->getCanvas()->get_height(), 0.01);
        $this->assertSame(1, $this->renderer->getCanvas()->get_page_count());
        $this->assertFalse($this->renderer->getOptions()->isRemoteEnabled());
        $this->assertStringNotContainsString('sender@example.org', $this->pages[0]);
        foreach ($payload as $value) {
            $this->assertStringContainsString(trim($value), $this->pages[0]);
        }
    }

    public function test_cover_shows_the_fax_number_when_confirmation_email_is_disabled(): void
    {
        (new FaxSendService())->generateFaxCoverPage([
            'from' => '',
            'fax_caller_id_number' => '+12025550128',
            'body' => 'Please review.',
        ], $this->directory.'/cover.pdf');

        $this->assertStringContainsString('+12025550128', $this->pages[0]);
    }

    public function test_long_message_flows_onto_more_pages_without_repeating_the_footer_or_falling_back_to_email(): void
    {
        (new FaxSendService())->generateFaxCoverPage([
            'fax_destination' => '+12025550147',
            'from' => 'sender@example.org',
            'fax_caller_id_number' => null,
            'body' => str_repeat("A line of text.\n", 90).'Last line',
            'fax_footer' => 'End of cover',
        ], $this->directory.'/cover.pdf');

        $this->assertGreaterThan(1, $this->renderer->getCanvas()->get_page_count());
        $this->assertStringNotContainsStringIgnoringCase('From', $this->pages[0]);
        $this->assertStringNotContainsString('sender@example.org', implode('', $this->pages));
        $this->assertStringContainsString('Last line', implode('', $this->pages));
        $this->assertSame(1, substr_count(implode('', $this->pages), 'End of cover'));
    }

    public function test_cover_embeds_a_configured_local_truetype_font(): void
    {
        $font = $this->directory.'/local.ttf';
        File::copy(base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSerif.ttf'), $font);
        $path = $this->directory.'/cover.pdf';
        (new FaxSendService())->generateFaxCoverPage([
            'fax_cover_font' => $font,
            'body' => 'Custom font',
        ], $path);

        $this->assertStringContainsString('DejaVuSerif', File::get($path));
    }

    public function test_legacy_font_family_name_selects_the_bundled_equivalent(): void
    {
        $path = $this->directory.'/cover.pdf';
        (new FaxSendService())->generateFaxCoverPage([
            'fax_cover_font' => 'dejavusansmono',
            'body' => 'Monospace message',
        ], $path);

        $this->assertStringContainsString('DejaVuSansMono', File::get($path));
    }
}
