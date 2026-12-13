<?php

namespace App\Tests\Functional;

use App\Controller\Public\PrivacyController;

class PrivacyTest extends FunctionalTestCase
{
    public function testPageAnswersWithoutSession(): void
    {
        $this->client->request('GET', $this->www('/confidentialite'));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Confidentialité');
        self::assertSelectorTextContains('main, body', 'Google');
    }

    public function testFooterLinksToThePage(): void
    {
        $this->client->request('GET', $this->www('/login'));

        self::assertSelectorExists('footer a[href="/confidentialite"]');
    }

    public function testMicrosoftAssociationNamesTheApplication(): void
    {
        $this->client->disableReboot();
        static::getContainer()->set(PrivacyController::class, new PrivacyController('4c72a124-da78-4736-a068-3529f2511888'));
        static::getContainer()->get(PrivacyController::class)->setContainer(static::getContainer());

        $this->client->request('GET', $this->www('/.well-known/microsoft-identity-association.json'));

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['associatedApplications' => [['applicationId' => '4c72a124-da78-4736-a068-3529f2511888']]],
            json_decode((string) $this->client->getResponse()->getContent(), true),
        );
    }

    public function testMicrosoftAssociationIsAbsentWithoutTheVariable(): void
    {
        $this->client->request('GET', $this->www('/.well-known/microsoft-identity-association.json'));

        self::assertResponseStatusCodeSame(404);
    }
}
