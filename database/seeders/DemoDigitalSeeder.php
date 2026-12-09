<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Services\DigitalFiles;
use App\Services\ImageStorage;
use GdImage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Demo digital products (e-books, templates, courses, presets) for showing the
 * Pixel template and digital downloads:
 *
 *   php artisan db:seed --class=DemoDigitalSeeder
 *
 * Like the other demo seeders it only adds what's missing. Covers are drawn
 * with GD (no bundled images needed); the files are small sample downloads.
 */
class DemoDigitalSeeder extends Seeder
{
    /** slug => [name, description, cover style, [from, to] colours] */
    public const CATEGORIES = [
        'e-books' => ['E-books & Guides', 'Practical guides you can read on any phone, tablet or computer.', 'book', ['#4338CA', '#7C3AED']],
        'templates' => ['Templates & Planners', 'Ready-to-use planners, spreadsheets and document kits.', 'sheet', ['#0F766E', '#14B8A6']],
        'courses' => ['Online Courses', 'Step-by-step video lessons with workbooks, at your own pace.', 'video', ['#BE185D', '#F97316']],
        'presets-and-audio' => ['Presets & Audio', 'Photo presets, sample packs and sounds for creators.', 'wave', ['#1D4ED8', '#06B6D4']],
    ];

    public static function products(): array
    {
        return [
            'small-business-money-guide' => [
                'category' => 'e-books', 'cover' => 'book', 'colors' => ['#312E81', '#6D28D9'], 'days' => 1,
                'name' => 'The Small Business Money Guide', 'price' => 7500, 'compare' => 10000, 'featured' => true, 'new' => true,
                'short' => 'Plain-English money habits for small business owners: pricing, cash flow, saving and growing profit.',
                'description' => "Stop guessing with your business money. This 120-page guide walks you through the money basics every small business needs, with worked examples and templates.\n\n## What's inside\n\n- How to price your products for profit\n- A simple weekly cash-flow routine\n- Separating business and personal money\n- Saving for slow months and growth\n- 12 printable worksheets\n\n## Formats\n\nPDF for printing and reading on a computer, EPUB for phones and e-readers.",
                'files' => [['The Small Business Money Guide (PDF)', 'money-guide.pdf'], ['E-reader edition (EPUB)', 'money-guide.epub']],
                'limit' => 5, 'expiry' => null,
            ],
            'content-planner-2027' => [
                'category' => 'templates', 'cover' => 'sheet', 'colors' => ['#0F766E', '#2DD4BF'], 'days' => 3,
                'name' => 'Instagram Content Planner 2027', 'price' => 5000, 'compare' => null, 'featured' => true, 'new' => true,
                'short' => 'Plan a whole year of posts in an afternoon: monthly themes, caption prompts and a posting tracker.',
                'description' => "Never wonder what to post again. Print it, or edit it in Canva with the included link.\n\n- 12 monthly content calendars\n- 365 caption prompts\n- Hashtag and analytics tracker\n- Printable PDF + editable Canva template",
                'files' => [['Printable planner (PDF)', 'content-planner-2027.pdf'], ['Editable Canva template', 'https://www.canva.com/']],
                'limit' => null, 'expiry' => null,
            ],
            'social-media-masterclass' => [
                'category' => 'courses', 'cover' => 'video', 'colors' => ['#9D174D', '#F97316'], 'days' => 2,
                'name' => 'Social Media Marketing Masterclass', 'price' => 25000, 'compare' => 35000, 'featured' => true, 'new' => false,
                'short' => '6 hours of video lessons on growing a business page, with a workbook and lifetime access.',
                'description' => "Learn the exact steps to turn followers into customers.\n\n## Course outline\n\n1. Setting up a page that sells\n2. Content that people share\n3. Running your first ad for under ₦5,000\n4. Turning DMs into orders\n5. Measuring what works\n\nIncludes a 40-page workbook and access to all future lessons.",
                'files' => [['Watch the course', 'https://vimeo.com/'], ['Course workbook (PDF)', 'masterclass-workbook.pdf']],
                'limit' => null, 'expiry' => 365,
            ],
            'warm-film-lightroom-presets' => [
                'category' => 'presets-and-audio', 'cover' => 'photos', 'colors' => ['#C2410C', '#FBBF24'], 'days' => 5,
                'name' => 'Warm Film Lightroom Presets', 'price' => 6500, 'compare' => null, 'featured' => false, 'new' => true,
                'short' => '20 warm, film-inspired presets for Lightroom desktop and mobile. One tap to a consistent feed.',
                'description' => "Give every photo the same warm, timeless look.\n\n- 20 presets (desktop .xmp and mobile .dng)\n- Works with Lightroom Classic, CC and the free mobile app\n- Installation guide included",
                'files' => [['Preset pack (ZIP)', 'warm-film-presets.zip'], ['Installation guide (PDF)', 'preset-install-guide.pdf']],
                'limit' => 3, 'expiry' => 30,
            ],
            'freelancer-invoice-contract-kit' => [
                'category' => 'templates', 'cover' => 'sheet', 'colors' => ['#1E293B', '#475569'], 'days' => 9,
                'name' => 'Freelancer Invoice & Contract Kit', 'price' => 4000, 'compare' => null, 'featured' => false, 'new' => false,
                'short' => 'Professional invoice, quote and client contract templates you can edit in Word and Excel.',
                'description' => "Look professional from your first client.\n\n- Invoice and quote templates (Excel)\n- Client contract and project brief (Word)\n- Late-payment reminder emails",
                'files' => [['Contract & brief (DOCX)', 'freelancer-contract.docx'], ['Invoices & quotes (XLSX)', 'freelancer-invoices.xlsx']],
                'limit' => null, 'expiry' => null,
            ],
            'free-business-starter-checklist' => [
                'category' => 'e-books', 'cover' => 'book', 'colors' => ['#065F46', '#10B981'], 'days' => 4,
                'name' => 'Free: Business Starter Checklist', 'price' => 0, 'compare' => null, 'featured' => true, 'new' => true,
                'short' => 'A free one-page checklist of everything to sort out before you launch. Download it instantly.',
                'description' => "Registering your business, opening an account, setting prices, your first marketing: all on one page.\n\nFree to download: just check out with your email.",
                'files' => [['Business starter checklist (PDF)', 'starter-checklist.pdf']],
                'limit' => null, 'expiry' => null,
            ],
            'afrobeats-sample-pack-vol-1' => [
                'category' => 'presets-and-audio', 'cover' => 'wave', 'colors' => ['#1E3A8A', '#06B6D4'], 'days' => 7,
                'name' => 'Afrobeats Sample Pack Vol. 1', 'price' => 12000, 'compare' => 15000, 'featured' => false, 'new' => true,
                'short' => '150 royalty-free drum loops, one-shots and melodies for your next Afrobeats production.',
                'description' => "Studio-quality sounds, ready to drop into any DAW.\n\n- 60 drum loops, 50 one-shots, 40 melodic loops\n- 24-bit WAV, tempo and key labelled\n- Royalty-free for commercial releases",
                'files' => [['Sample pack (ZIP)', 'afrobeats-vol-1.zip']],
                'limit' => 3, 'expiry' => null,
            ],
            'wedding-budget-spreadsheet' => [
                'category' => 'templates', 'cover' => 'sheet', 'colors' => ['#9F1239', '#FB7185'], 'days' => 14,
                'name' => 'Wedding Budget Spreadsheet', 'price' => 3500, 'compare' => null, 'featured' => false, 'new' => false,
                'short' => 'Track every naira of your big day: budget, vendors, guest list and payment schedule in one sheet.',
                'description' => "Plan calmly with a budget that adds itself up.\n\n- Budget by category with totals\n- Vendor contacts and deposits\n- Guest list with RSVP tracker\n- Works in Excel and Google Sheets",
                'files' => [['Wedding budget (XLSX)', 'wedding-budget.xlsx']],
                'limit' => null, 'expiry' => null,
            ],
        ];
    }

    public function run(): void
    {
        $order = (int) Category::query()->max('sort_order') + 1;
        foreach (self::CATEGORIES as $slug => [$name, $description, $style, $colors]) {
            if (Category::query()->where('slug', $slug)->exists()) {
                continue;
            }
            Category::query()->create([
                'slug' => $slug,
                'name' => $name,
                'description' => $description,
                'image_path' => $this->cover($style, $colors, 'categories', 1200, 1200),
                'sort_order' => $order++,
                'is_published' => true,
                'is_featured' => true,
            ]);
        }

        $categories = Category::query()->pluck('id', 'slug');
        foreach (self::products() as $slug => $p) {
            if (Product::query()->where('slug', $slug)->exists()) {
                continue;
            }
            $at = now()->subDays($p['days'])->setTime(9, 0);
            $product = new Product([
                'name' => $p['name'],
                'slug' => $slug,
                'type' => 'digital',
                'short_description' => $p['short'],
                'description' => $p['description'],
                'price' => $p['price'],
                'compare_at_price' => $p['compare'],
                'category_id' => $categories[$p['category']] ?? null,
                'availability' => 'in_stock',
                'is_featured' => $p['featured'],
                'is_new_arrival' => $p['new'],
                'status' => Product::STATUS_PUBLISHED,
                'published_at' => $at,
                'download_limit' => $p['limit'],
                'download_expiry_days' => $p['expiry'],
            ]);
            $product->created_at = $at;
            $product->updated_at = $at;
            $product->save();

            if ($path = $this->cover($p['cover'], $p['colors'], 'products', 1600, 1200)) {
                $product->images()->create(['path' => $path, 'alt' => $p['name'], 'sort_order' => 0, 'is_primary' => true]);
            }
            foreach ($p['files'] as $i => [$label, $file]) {
                $product->files()->create(str_starts_with($file, 'https://')
                    ? ['kind' => 'link', 'name' => $label, 'url' => $file, 'sort_order' => $i]
                    : ['kind' => 'file', 'name' => $label, 'sort_order' => $i, ...$this->sampleFile($file, $p['name'])]);
            }
            $product->syncDigitalFormats();
        }

        $this->command?->info('Demo digital products are ready.');
    }

    /** A small sample download (a real one-page PDF for .pdf files). */
    protected function sampleFile(string $name, string $product): array
    {
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $body = $ext === 'pdf'
            ? self::pdf("{$product}: demo download")
            : "Demo file for {$product}.\nIn a real shop this would be the product file.\n";
        $path = now()->format('Y/m').'/'.Str::random(40).'.'.$ext;
        Storage::disk(DigitalFiles::DISK)->put($path, $body);

        return ['path' => $path, 'original_name' => $name, 'size' => strlen($body), 'mime' => null];
    }

    /** Minimal valid single-page PDF with one line of text. */
    public static function pdf(string $text): string
    {
        $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], preg_replace('/[^\x20-\x7E]/', '-', $text));
        $stream = "BT /F1 20 Tf 72 720 Td ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer'."\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /* ------------------------------------------------------------------ */
    /* Covers: a gradient with a simple mockup (book, sheet, video…).      */
    /* ------------------------------------------------------------------ */

    protected function cover(string $style, array $colors, string $profile, int $w, int $h): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, true);
        [$a, $b] = [self::rgb($colors[0]), self::rgb($colors[1])];
        for ($y = 0; $y < $h; $y++) {
            $t = $y / max(1, $h - 1);
            imageline($img, 0, $y, $w, $y, imagecolorallocate($img, ...array_map(fn ($i) => (int) round($a[$i] + ($b[$i] - $a[$i]) * $t), [0, 1, 2])));
        }
        // Soft light circles for depth.
        $glow = imagecolorallocatealpha($img, 255, 255, 255, 112);
        imagefilledellipse($img, (int) ($w * 0.86), (int) ($h * 0.12), (int) ($w * 0.62), (int) ($w * 0.62), $glow);
        imagefilledellipse($img, (int) ($w * 0.08), (int) ($h * 0.95), (int) ($w * 0.5), (int) ($w * 0.5), $glow);

        $s = min($w, $h) / 1200;
        $cx = (int) ($w / 2);
        $cy = (int) ($h / 2);
        $white = imagecolorallocate($img, 255, 255, 255);
        $shadow = imagecolorallocatealpha($img, 0, 0, 0, 95);
        $soft = imagecolorallocatealpha($img, 255, 255, 255, 60);
        $ink = imagecolorallocate($img, ...$a);
        $ink2 = imagecolorallocate($img, ...$b);
        $line = imagecolorallocate($img, 226, 232, 240);

        match ($style) {
            'book' => $this->book($img, $cx, $cy, $s, $white, $shadow, $ink, $ink2, $line),
            'sheet' => $this->sheet($img, $cx, $cy, $s, $white, $shadow, $ink, $line),
            'video' => $this->video($img, $cx, $cy, $s, $white, $shadow, $soft),
            'photos' => $this->photos($img, $cx, $cy, $s, $white, $shadow, $a, $b),
            default => $this->wave($img, $cx, $cy, $s, $white, $soft),
        };

        $tmp = tempnam(sys_get_temp_dir(), 'cover').'.png';
        imagepng($img, $tmp);
        imagedestroy($img);
        try {
            return app(ImageStorage::class)->store($tmp, $profile);
        } finally {
            @unlink($tmp);
        }
    }

    protected function book(GdImage $img, int $cx, int $cy, float $s, int $white, int $shadow, int $ink, int $ink2, int $line): void
    {
        [$bw, $bh] = [(int) (520 * $s), (int) (700 * $s)];
        [$x, $y] = [$cx - (int) ($bw / 2), $cy - (int) ($bh / 2)];
        self::box($img, $x + (int) (28 * $s), $y + (int) (34 * $s), $bw, $bh, (int) (22 * $s), $shadow);
        self::box($img, $x, $y, $bw, $bh, (int) (22 * $s), $white);
        imagefilledrectangle($img, $x + (int) (22 * $s), $y, $x + (int) (52 * $s), $y + $bh, $line); // spine shadow
        self::box($img, $x + (int) (90 * $s), $y + (int) (80 * $s), $bw - (int) (150 * $s), (int) (250 * $s), (int) (18 * $s), $ink);
        imagefilledellipse($img, $x + $bw - (int) (130 * $s), $y + (int) (205 * $s), (int) (150 * $s), (int) (150 * $s), $ink2);
        foreach ([0, 1, 2, 3] as $i) {
            $len = [300, 340, 260, 200][$i];
            self::box($img, $x + (int) (90 * $s), $y + (int) ((400 + $i * 56) * $s), (int) ($len * $s), (int) (22 * $s), (int) (11 * $s), $line);
        }
    }

    protected function sheet(GdImage $img, int $cx, int $cy, float $s, int $white, int $shadow, int $ink, int $line): void
    {
        [$bw, $bh] = [(int) (880 * $s), (int) (620 * $s)];
        [$x, $y] = [$cx - (int) ($bw / 2), $cy - (int) ($bh / 2)];
        self::box($img, $x + (int) (24 * $s), $y + (int) (30 * $s), $bw, $bh, (int) (24 * $s), $shadow);
        self::box($img, $x, $y, $bw, $bh, (int) (24 * $s), $white);
        self::box($img, $x, $y, $bw, (int) (90 * $s), (int) (24 * $s), $ink);
        imagefilledrectangle($img, $x, $y + (int) (60 * $s), $x + $bw, $y + (int) (90 * $s), $ink);
        [$cols, $rows] = [5, 6];
        $cw = ($bw - (int) (80 * $s)) / $cols;
        $rh = ($bh - (int) (160 * $s)) / $rows;
        for ($r = 0; $r < $rows; $r++) {
            for ($c = 0; $c < $cols; $c++) {
                $fill = ($r + $c) % 4 === 0 ? $ink : $line;
                self::box($img, (int) ($x + 40 * $s + $c * $cw), (int) ($y + 125 * $s + $r * $rh), (int) ($cw - 14 * $s), (int) ($rh - 16 * $s), (int) (8 * $s), $fill);
            }
        }
    }

    protected function video(GdImage $img, int $cx, int $cy, float $s, int $white, int $shadow, int $soft): void
    {
        [$bw, $bh] = [(int) (960 * $s), (int) (560 * $s)];
        [$x, $y] = [$cx - (int) ($bw / 2), $cy - (int) ($bh / 2)];
        $dark = imagecolorallocatealpha($img, 15, 23, 42, 20);
        self::box($img, $x + (int) (24 * $s), $y + (int) (30 * $s), $bw, $bh, (int) (30 * $s), $shadow);
        self::box($img, $x, $y, $bw, $bh, (int) (30 * $s), $dark);
        imagefilledellipse($img, $cx, $cy - (int) (20 * $s), (int) (190 * $s), (int) (190 * $s), $white);
        $r = (int) (46 * $s);
        $py = $cy - (int) (20 * $s);
        imagefilledpolygon($img, [$cx - (int) ($r * 0.6), $py - $r, $cx - (int) ($r * 0.6), $py + $r, $cx + $r, $py], imagecolorallocate($img, 15, 23, 42));
        self::box($img, $x + (int) (50 * $s), $y + $bh - (int) (70 * $s), $bw - (int) (100 * $s), (int) (14 * $s), (int) (7 * $s), $soft);
        self::box($img, $x + (int) (50 * $s), $y + $bh - (int) (70 * $s), (int) (($bw - 100 * $s) * 0.4), (int) (14 * $s), (int) (7 * $s), $white);
    }

    protected function photos(GdImage $img, int $cx, int $cy, float $s, int $white, int $shadow, array $a, array $b): void
    {
        foreach ([[-260, 40, 0.75], [0, -30, 1.0], [260, 50, 0.6]] as $i => [$dx, $dy, $mix]) {
            $size = (int) (380 * $s);
            $x = $cx + (int) ($dx * $s) - (int) ($size / 2);
            $y = $cy + (int) ($dy * $s) - (int) ($size / 2);
            self::box($img, $x + (int) (18 * $s), $y + (int) (22 * $s), $size, $size, (int) (20 * $s), $shadow);
            self::box($img, $x, $y, $size, $size, (int) (20 * $s), $white);
            $pad = (int) (20 * $s);
            $tone = imagecolorallocate($img, ...array_map(fn ($k) => (int) ($a[$k] * $mix + $b[$k] * (1 - $mix)), [0, 1, 2]));
            self::box($img, $x + $pad, $y + $pad, $size - 2 * $pad, $size - 2 * $pad, (int) (12 * $s), $tone);
            imagefilledellipse($img, $x + (int) ($size * 0.7), $y + (int) ($size * 0.32), (int) (70 * $s), (int) (70 * $s), imagecolorallocatealpha($img, 255, 255, 255, 40));
        }
    }

    protected function wave(GdImage $img, int $cx, int $cy, float $s, int $white, int $soft): void
    {
        $bars = 34;
        $gap = (int) (26 * $s);
        $start = $cx - (int) (($bars * $gap) / 2);
        for ($i = 0; $i < $bars; $i++) {
            $height = (int) ((80 + 300 * abs(sin($i * 0.55)) * (0.55 + 0.45 * abs(cos($i * 0.21)))) * $s);
            self::box($img, $start + $i * $gap, $cy - (int) ($height / 2), (int) (14 * $s), $height, (int) (7 * $s), $i % 5 === 0 ? $soft : $white);
        }
    }

    /** Filled rounded rectangle. */
    protected static function box(GdImage $img, int $x, int $y, int $w, int $h, int $r, int $color): void
    {
        $r = max(0, min($r, (int) ($w / 2), (int) ($h / 2)));
        imagefilledrectangle($img, $x + $r, $y, $x + $w - $r, $y + $h, $color);
        imagefilledrectangle($img, $x, $y + $r, $x + $r - 1, $y + $h - $r, $color);
        imagefilledrectangle($img, $x + $w - $r + 1, $y + $r, $x + $w, $y + $h - $r, $color);
        if ($r > 0) {
            // Quarter circles only, so see-through colours (shadows) don't darken where pieces overlap.
            foreach ([[$x + $r, $y + $r, 180, 270], [$x + $w - $r, $y + $r, 270, 360], [$x + $r, $y + $h - $r, 90, 180], [$x + $w - $r, $y + $h - $r, 0, 90]] as [$ex, $ey, $from, $to]) {
                imagefilledarc($img, $ex, $ey, 2 * $r, 2 * $r, $from, $to, $color, IMG_ARC_PIE);
            }
        }
    }

    protected static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }
}
