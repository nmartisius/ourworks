<?php

namespace Tests\Feature;

use App\LegalPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class LegalPageTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['terms', 'Terms of Service'])]
    #[TestWith(['privacy', 'Privacy Policy'])]
    #[TestWith(['legal-notice', 'Legal notice'])]
    public function test_legal_pages_are_public(string $page, string $title): void
    {
        $this->getJson("/api/v1/legal/{$page}")
            ->assertOk()
            ->assertJsonPath('data.title', $title)
            ->assertJsonPath('data.version', LegalPage::from($page)->version())
            ->assertJsonPath('data.html', fn (string $html): bool => str_contains($html, '<h2>'));
    }

    public function test_unknown_pages_are_not_found(): void
    {
        $this->getJson('/api/v1/legal/cookies')->assertNotFound();
    }
}
