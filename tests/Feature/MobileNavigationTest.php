<?php

namespace Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MobileNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_navigation_has_five_items_and_the_more_panel_has_guest_actions(): void
    {
        $page = $this->html($this->get(route('home')));
        $items = $page->query('//*[@id="mobile-navigation"]/ul/li/*');

        $this->assertSame(['ホーム', 'メニュー', '予約', '自分の予約', 'その他'], array_map(
            fn ($item) => trim($item->textContent), iterator_to_array($items),
        ));
        foreach (['home', 'menus.index', 'reservations.create', 'reservations.index'] as $index => $route) {
            $this->assertSame(route($route), $items->item($index)->getAttribute('href'));
        }
        $this->assertSame(5, $page->query('//*[@id="mobile-navigation"]//i[@aria-hidden="true"]')->length);
        $this->assertSame('page', $items->item(0)->getAttribute('aria-current'));
        $this->assertSame('dialog', $items->item(4)->getAttribute('aria-haspopup'));
        $this->assertSame('mobile-nav-more', $items->item(4)->getAttribute('aria-controls'));
        $this->assertSame('mobile-nav-more-title', $page->evaluate('string(//*[@id="mobile-nav-more"]/@aria-labelledby)'));
        $this->assertSame(1, $page->query('//*[@id="mobile-nav-more"]//button[@data-bs-dismiss="offcanvas"]')->length);
        $this->assertSame([route('register'), route('login')], $this->moreLinks($page));
        $this->assertSame(0, $page->query('//*[@id="mobile-nav-more"]//form')->length);
    }

    public function test_member_more_panel_has_pet_link_and_post_logout_with_csrf(): void
    {
        $this->actingAs(User::factory()->create());
        $page = $this->html($this->get(route('pets.index')));

        $this->assertSame([route('pets.index')], $this->moreLinks($page));
        $this->assertSame('true', $page->evaluate('string(//*[@id="mobile-navigation"]//button/@aria-current)'));
        $this->assertSame('page', $page->evaluate('string(//*[@id="mobile-nav-more"]//a/@aria-current)'));
        $form = $page->query('//*[@id="mobile-nav-more"]//form')->item(0);
        $this->assertSame('POST', $form->getAttribute('method'));
        $this->assertSame(route('logout'), $form->getAttribute('action'));
        $this->assertSame(1, $page->query('.//input[@name="_token" and @type="hidden"]', $form)->length);

        $page = $this->html($this->get(route('reservations.index')));
        $current = $page->query('//*[@id="mobile-navigation"]//*[@aria-current]');
        $this->assertSame(1, $current->length);
        $this->assertSame(route('reservations.index'), $current->item(0)->getAttribute('href'));
    }

    public function test_admin_more_panel_uses_the_existing_admin_gate(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $page = $this->html($this->get(route('admin.index')));

        $this->assertSame([route('pets.index'), route('admin.index')], $this->moreLinks($page));
        $this->assertSame('true', $page->evaluate('string(//*[@id="mobile-navigation"]//button/@aria-current)'));
        $this->assertSame(route('admin.index'), $page->evaluate('string(//*[@id="mobile-nav-more"]//a[@aria-current="page"]/@href)'));
    }

    private function html(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($response->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }

    private function moreLinks(DOMXPath $page): array
    {
        return array_map(fn ($link) => $link->getAttribute('href'), iterator_to_array($page->query('//*[@id="mobile-nav-more"]//a')));
    }
}
