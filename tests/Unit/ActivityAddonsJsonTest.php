<?php

namespace Tests\Unit;

use App\Support\ActivityAddonsJson;
use InvalidArgumentException;
use Tests\TestCase;

class ActivityAddonsJsonTest extends TestCase
{
    public function test_round_trip_and_api_object_format(): void
    {
        $names = ['@ace', '@CBA_A3', '@Zeus Enhanced'];
        $this->assertSame($names, ActivityAddonsJson::decode(ActivityAddonsJson::encode($names)));
        $this->assertSame($names, ActivityAddonsJson::decode(json_encode(['addons' => $names])));
        $this->assertSame([], ActivityAddonsJson::decode('[]'));
    }

    public function test_names_are_trimmed_and_deduplicated(): void
    {
        $this->assertSame(['@ACE', '@CBA_A3'], ActivityAddonsJson::decode('[" @ACE ", "@ace", "@CBA_A3"]'));
    }

    public function test_unknown_and_ambiguous_names_are_reported(): void
    {
        $this->assertSame(['ids' => ['2'], 'missing' => ['@unknown', '@duplicate']],
            ActivityAddonsJson::matchNames(['@ACE', '@unknown', '@duplicate'], [2 => '@ace', 3 => '@duplicate', 4 => '@DUPLICATE']));
    }

    public function test_invalid_json_and_non_string_entries_are_rejected(): void
    {
        foreach (['{', '{"0":"@ace"}', '{"addons":{"0":"@ace"}}', '[123]', '[""]', 'null'] as $json) {
            try {
                ActivityAddonsJson::decode($json);
                $this->fail('Invalid JSON accepted: '.$json);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
