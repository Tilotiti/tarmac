<?php

namespace App\Tests\Functional;

/**
 * Le guide lu dans tests/fixtures/guide (config/services.yaml, when@test).
 */
class GuideTest extends FunctionalTestCase
{
    public function testHomeListsCategories(): void
    {
        $this->client->request('GET', $this->www('/guide'));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h2', 'Guide de test');
        $this->assertSelectorTextContains('[data-test="guide-category"]', 'Entretien');
        $this->assertSelectorExists('a[href="/guide/entretien/les-taches"]');
    }

    public function testPageRendersCalloutTocAndImage(): void
    {
        $this->client->request('GET', $this->www('/guide/entretien/les-taches'));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.alert-success .guide-callout-title', 'Astuce');
        $this->assertSelectorTextContains('.guide-toc', 'Créer une tâche');
        $this->assertSelectorExists('#h-le-detail');
        $this->assertSelectorExists('.guide-content img[src^="/guide/images/entretien/images/taches-1.webp?v="]');
        $this->assertSelectorTextContains('body', 'Captures vérifiées le 13/12/2026.');
        $this->assertSelectorExists('a[rel="next"][href="/guide/entretien/plans"]');
    }

    public function testCategoryListsItsPages(): void
    {
        $this->client->request('GET', $this->www('/guide/entretien'));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.list-group', 'Une page de test.');
    }

    public function testUnknownPageIs404(): void
    {
        $this->client->request('GET', $this->www('/guide/entretien/inconnue'));
        $this->assertResponseStatusCodeSame(404);
    }

    public function testFileNameRedirectsToSlug(): void
    {
        $this->client->request('GET', $this->www('/guide/entretien/taches'));
        $this->assertResponseRedirects('/guide/entretien/les-taches', 301);
    }

    public function testImageIsServed(): void
    {
        $this->client->request('GET', $this->www('/guide/images/entretien/images/taches-1.webp'));

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'image/webp');
    }

    public function testImageOutsideImagesIs404(): void
    {
        foreach (['/guide/images/entretien/taches.md', '/guide/images/../index.webp', '/guide/images/entretien/images/absente.webp'] as $path) {
            $this->client->request('GET', $this->www($path));
            $this->assertResponseStatusCodeSame(404, $path);
        }
    }

    public function testOldAnchorsLeadToTheirPage(): void
    {
        $this->client->request('GET', $this->www('/guide'));

        $this->assertStringContainsString('"plans":"\/guide\/entretien\/plans"', $this->client->getResponse()->getContent());
    }
}
