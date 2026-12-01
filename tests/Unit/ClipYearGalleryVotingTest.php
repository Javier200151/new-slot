<?php

namespace Tests\Unit;

use Tests\TestCase;

class ClipYearGalleryVotingTest extends TestCase
{
    public function test_gallery_only_displays_personal_vote_and_viewer_handles_voting(): void
    {
        $gallery = file_get_contents(resource_path('views/clips/year.blade.php'));
        $viewer = file_get_contents(resource_path('views/clips/partials/viewer.blade.php'));
        $script = file_get_contents(public_path('js/community-clips.js'));
        $css = file_get_contents(public_path('css/community-clips.css'));

        $this->assertStringNotContainsString("route('clips.year.vote'", $gallery);
        $this->assertStringNotContainsString('name="skulls"', $gallery);
        $this->assertStringContainsString('No votado', $gallery);
        $this->assertStringContainsString('data-year-vote-status', $gallery);
        $this->assertStringContainsString('data-clip-vote-form', $viewer);
        $this->assertStringContainsString('name="skulls"', $viewer);
        $this->assertStringContainsString("'nomination_id' => \$nomination->id", $viewer);
        $this->assertStringContainsString('clip.candidate.previous_vote = Number(result.skulls)', $script);
        $this->assertStringContainsString('status.dataset.yearVoteStatus === String(clip.candidate.nomination_id)', $script);
        $this->assertStringContainsString('grid-template-columns:repeat(2,minmax(0,1fr))', $css);
        $this->assertStringContainsString('grid-template-columns:repeat(5,minmax(0,1fr))', $css);
    }
}
