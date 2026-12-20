<?php

namespace App\Tests\Controller;

use App\Photo\Visibility;
use App\Tests\GalleryTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Dotenv\Dotenv;

final class SecurityTest extends WebTestCase
{
    use GalleryTrait;

    /** Le mot de passe dont .env.test donne le hash. */
    private const string PASSWORD = 'photographe-test';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->clearRateLimits();
    }

    public function testLoginAndLogout(): void
    {
        $this->createAlbum('Famille', Visibility::Private);

        $this->logInWithTheForm(self::PASSWORD);

        $this->assertResponseRedirects('/');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('main', 'Famille');
        $this->assertSelectorExists('a[href="/gestion/albums/nouveau"]');

        $this->client->submitForm('Se déconnecter');

        $this->assertResponseRedirects('/');
        $this->client->followRedirect();
        $this->assertSelectorTextNotContains('main', 'Famille');
        $this->client->request('GET', '/gestion/albums/nouveau');
        $this->assertResponseRedirects('/connexion');
    }

    public function testWrongPasswordIsRefused(): void
    {
        $this->logInWithTheForm('mauvais mot de passe');

        $this->assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        $this->assertSelectorTextSame('.form-errors li', 'Erreur : Identifiants invalides.');
        $this->assertInputValueSame('_username', 'photographe');
        $this->assertInputValueSame('_password', '');
    }

    public function testLoginIsThrottled(): void
    {
        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->logInWithTheForm('mauvais mot de passe');
            $this->client->followRedirect();
            $this->assertSelectorTextContains('.form-errors', 'Identifiants invalides.');
        }

        // Le sixième essai est refusé, même avec le bon mot de passe.
        $this->logInWithTheForm(self::PASSWORD);

        $this->client->followRedirect();
        $this->assertSelectorTextContains('.form-errors', 'Trop de tentatives de connexion échouées, veuillez réessayer dans 15 minutes.');
        $this->client->request('GET', '/gestion/albums/nouveau');
        $this->assertResponseRedirects('/connexion');
    }

    public function testForgedLoginIsRefused(): void
    {
        $this->client->request('POST', '/connexion', ['_username' => 'photographe', '_password' => self::PASSWORD, '_csrf_token' => 'csrf-token'], server: ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        $this->client->followRedirect();
        $this->assertSelectorExists('.form-errors');
        $this->client->request('GET', '/gestion/albums/nouveau');
        $this->assertResponseRedirects('/connexion');
    }

    /**
     * Le hash contient des « $ » : sans guillemets simples, Dotenv les lirait comme des variables.
     */
    public function testDevHashInDotEnvMatchesTheDocumentedPassword(): void
    {
        $values = new Dotenv()->parse((string) file_get_contents(\dirname(__DIR__, 2).'/.env'));

        $this->assertArrayHasKey('PHOTOGRAPHER_PASSWORD_HASH', $values);
        $this->assertTrue(password_verify('photographe-dev', $values['PHOTOGRAPHER_PASSWORD_HASH']));
    }

    private function logInWithTheForm(string $password): void
    {
        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['_username' => 'photographe', '_password' => $password]);
    }
}
