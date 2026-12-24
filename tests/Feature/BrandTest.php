<?php

namespace Tests\Feature;

use App\Models\LoyaltyCard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BrandTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function names(): array
    {
        return [
            'Arabic' => ['ar', 'تعال', 'T3al'],
            'English' => ['en', 'T3al', 'تعال'],
        ];
    }

    #[DataProvider('names')]
    public function test_the_logo_says_the_name_in_the_language_of_the_page(string $locale, string $name, string $otherName): void
    {
        $this->withUnencryptedCookie('locale', $locale)->get('/')
            ->assertOk()
            ->assertSee('aria-label="'.$name.'"', false)
            ->assertDontSee('aria-label="'.$otherName.'"', false);
    }

    public function test_every_picture_of_the_logo_exists_and_has_a_new_address_when_the_logo_changes(): void
    {
        $card = LoyaltyCard::factory()->create();
        $page = $this->get('/')->assertOk()->getContent();
        $homeScreenIcons = $this->get(route('cards.manifest', $card))->assertOk()->json('icons.*.src');

        preg_match_all('~(?:href|content)="([^"]+\.(?:ico|svg|png)[^"]*)"~', $page, $pictures);
        $addresses = [...$pictures[1], ...$homeScreenIcons];

        $this->assertCount(7, $addresses);

        foreach ($addresses as $address) {
            $this->assertFileExists(public_path((string) parse_url($address, PHP_URL_PATH)));
            $this->assertMatchesRegularExpression('/\?v=\d+$/', $address);
        }
    }
}
