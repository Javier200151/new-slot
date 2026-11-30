<?php

namespace Tests\Unit;

use App\Support\AddonDependencyGraph;
use Tests\TestCase;

class AddonDependencyGraphTest extends TestCase
{
    public function test_direct_and_transitive_cycles_are_rejected(): void
    {
        $this->assertTrue(AddonDependencyGraph::containsCycle(1, [1], []));
        $this->assertTrue(AddonDependencyGraph::containsCycle(1, [2], [2 => [3], 3 => [1]]));
        $this->assertFalse(AddonDependencyGraph::containsCycle(1, [2, 3], [2 => [4], 3 => [4]]));
        $this->assertFalse(AddonDependencyGraph::containsCycle(1, [], [2 => [1]]));
    }
}
