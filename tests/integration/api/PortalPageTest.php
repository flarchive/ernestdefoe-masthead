<?php

/*
 * This file is part of ernestdefoe/masthead.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ErnestDefoe\Masthead\Tests\integration\api;

use ErnestDefoe\Masthead\Tests\integration\MastheadTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * The portal's full page load: what the server puts in the HTML so the first
 * paint needs no second request (the hero picture's preload, Latest's list).
 */
class PortalPageTest extends MastheadTestCase
{
    /** @return array{0: string, 1: array<string, mixed>} the HTML and its JSON payload */
    private function page(?int $actor = null): array
    {
        $response = $this->send($this->request('GET', '/portal', $actor ? ['authenticatedAs' => $actor] : []));
        $this->assertSame(200, $response->getStatusCode());

        $html = (string) $response->getBody();
        preg_match('#<script id="flarum-json-payload" type="application/json">(.*?)</script>#s', $html, $m);

        return [$html, json_decode(html_entity_decode($m[1] ?? 'null'), true) ?? []];
    }

    #[Test]
    public function the_featured_pictures_download_starts_from_the_html()
    {
        [$html] = $this->page();

        // Story 1 is the feature; the &amp; is the HTML escape of its address.
        $this->assertStringContainsString('<link rel="preload" as="image" href="https://example.com/a.png?x=1&amp;y=2">', $html);
    }

    #[Test]
    public function no_picture_is_preloaded_when_the_hero_is_off()
    {
        $this->setting('ernestdefoe-masthead.hero_style', 'off');

        [$html] = $this->page();

        $this->assertStringNotContainsString('as="image"', $html);
    }

    #[Test]
    public function latest_ships_with_the_page_and_only_what_the_actor_may_read()
    {
        [, $payload] = $this->page();

        $latest = $payload['mastheadLatest'] ?? null;
        $this->assertIsArray($latest, 'The Latest tab is in the page');

        // Newest first; 3 is restricted, 4 hidden and 5 private to a guest.
        $this->assertSame(['1', '2', '6'], array_column($latest['data'], 'id'));
        $this->assertContains('tags', array_column($latest['included'], 'type'), 'The tag chips need their tags');
        $this->assertContains('users', array_column($latest['included'], 'type'));
    }

    #[Test]
    public function an_admin_gets_their_own_latest()
    {
        [, $payload] = $this->page(1);

        $this->assertContains('3', array_column($payload['mastheadLatest']['data'], 'id'));
    }
}
