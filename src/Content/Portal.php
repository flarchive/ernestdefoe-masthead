<?php

/*
 * This file is part of ernestdefoe/masthead.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ErnestDefoe\Masthead\Content;

use ErnestDefoe\Masthead\ActiveTheme;
use ErnestDefoe\Masthead\Portal\Payload;
use ErnestDefoe\Masthead\Settings;
use Flarum\Api\Client;
use Flarum\Extension\ExtensionManager;
use Flarum\Forum\Content\Index;
use Flarum\Frontend\Document;
use Flarum\Http\RequestUtil;
use Flarum\Http\UrlGenerator;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * The portal's server half: its data, in the page.
 *
 * Preloaded so a full page load paints the hero at once instead of waiting
 * for a second request, and rendered as plain links so a search engine (or a
 * reader with scripts off) still finds the front page's stories.
 */
final class Portal
{
    public function __construct(protected Payload $payload, protected UrlGenerator $url, protected ActiveTheme $theme, protected Index $index, protected Settings $settings, protected Client $api, protected ExtensionManager $extensions)
    {
    }

    public function __invoke(Document $document, Request $request): Document
    {
        /*
         * A visitor ernestdefoe/wardrobe is serving another theme has no
         * portal in their bundle: their app shows core's discussion list at
         * `/`. Hand them core's own index content (its preloaded list, its
         * crawlable links) rather than a portal payload nothing will read.
         */
        if (! $this->theme->for($request)) {
            return ($this->index)($document, $request);
        }

        $actor = RequestUtil::getActor($request);

        if (! $actor->can('viewForum')) {
            return $document;
        }

        $data = $this->payload->for($actor);
        $document->payload['mastheadPortal'] = $data;

        /*
         * The featured story's picture is the portal's largest paint, and the
         * browser would only find it once the app has booted and drawn the
         * hero. Named in the head, it downloads alongside the bundle instead
         * of after it.
         *
         * 🚨 No fetchpriority="high" here: the bundle has to arrive first, or
         * nothing paints at all. At the default priority the browser fetches
         * the picture behind the scripts (Lighthouse mobile, simulated: LCP
         * 7.4 s; high priority 7.6 s; no preload 7.8 s). The <img> itself
         * still asks for high priority once the hero is drawn.
         */
        $feature = $data['hero'][0] ?? null;
        if ($feature && ! empty($feature['image']) && $this->settings->look()['hero'] !== 'off') {
            $document->head[] = '<link rel="preload" as="image" href="'.e($feature['image']).'">';
        }

        /*
         * The first page of Latest discussions, as core's own endpoint gives
         * it to LatestPanel. Fetched in the browser after boot, it arrived a
         * round trip late and pushed everything below it down the page.
         */
        if ($latest = $this->latest($request)) {
            $document->payload['mastheadLatest'] = $latest;
        }

        $items = '';
        foreach ($data['hero'] as $story) {
            $href = $story['kind'] === 'article'
                ? $this->url->to('forum')->base().$story['url']
                : $this->url->to('forum')->route('discussion', ['id' => $story['slug']]);

            $items .= '<li><a href="'.e($href).'">'.e($story['title']).'</a></li>';
        }

        if ($items !== '') {
            $document->content = '<div class="container"><ul>'.$items.'</ul></div>';
        }

        return $document;
    }

    /**
     * The same request LatestPanel makes for its Latest tab (keep the two in
     * step): the actor's own view, through every extension's visibility
     * rules. Null when the API refuses it, and the panel then asks itself.
     */
    private function latest(Request $request): ?object
    {
        $include = ['user'];
        if ($this->extensions->isEnabled('flarum-tags')) {
            $include[] = 'tags';
        }
        if ($this->settings->showLastReply()) {
            $include[] = 'lastPostedUser';
        }

        $response = $this->api
            ->withParentRequest($request)
            ->withQueryParams(['page' => ['limit' => 8], 'sort' => '-lastPostedAt', 'include' => implode(',', $include)])
            ->get('/discussions');

        if ($response->getStatusCode() !== 200) {
            return null;
        }

        return json_decode((string) $response->getBody(), false);
    }
}
