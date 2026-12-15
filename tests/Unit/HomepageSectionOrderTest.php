<?php

namespace Tests\Unit;

use App\Support\HomepageSectionOrder;
use PHPUnit\Framework\TestCase;

class HomepageSectionOrderTest extends TestCase
{
    public function test_default_order_places_awards_after_news(): void
    {
        self::assertSame(['news', 'awards', 'instagram', 'photos', 'vods'], array_column(HomepageSectionOrder::normalize(null), 'section'));
    }

    public function test_invalid_and_duplicate_sections_are_ignored_and_missing_sections_restored(): void
    {
        $rows = [['section' => 'vods'], ['section' => 'contact'], ['section' => 'vods'], ['section' => ['news']], null, ['section' => 'photos']];
        self::assertSame(['vods', 'photos', 'news', 'awards', 'instagram'], array_column(HomepageSectionOrder::normalize($rows), 'section'));
    }
}
