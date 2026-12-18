<?php

namespace App\Tests\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Twig\Environment;

final class ErrorPageTest extends WebTestCase
{
    #[DataProvider('missingPages')]
    public function testNotFoundPageIsInFrench(string $url): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', $url);

        $this->assertResponseStatusCodeSame(404);
        $this->assertSelectorTextSame('h1', 'Cette page n\'existe pas.');
        $this->assertSame('/', $crawler->filter('main a')->attr('href'));
        // Elle garde la mise en page du site.
        $this->assertSelectorExists('link[href="/css/app.css"]');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function missingPages(): iterable
    {
        yield 'adresse inconnue' => ['/cette-page-n-existe-pas'];
        yield 'album inconnu' => ['/albums/inconnu'];
    }

    public function testOtherErrorsAreInFrench(): void
    {
        $client = static::createClient();

        $crawler = $client->request('POST', '/');

        $this->assertResponseStatusCodeSame(405);
        $this->assertSelectorTextSame('h1', 'Une erreur est survenue.');
        $this->assertSame('/', $crawler->filter('a')->attr('href'));
        $html = (string) $client->getResponse()->getContent();
        foreach (['Exception', 'Method Not Allowed', 'Symfony', 'vendor/', 'Stack'] as $detail) {
            $this->assertStringNotContainsString($detail, $html);
        }
    }

    /**
     * On rend le gabarit directement, comme le fait le gestionnaire d'erreurs pour tout code sans gabarit propre :
     * aucune page du site ne répond 500.
     */
    public function testGenericTemplateIsStandaloneAndIsUsedForServerErrors(): void
    {
        $twig = static::getContainer()->get(Environment::class);

        $html = $twig->render('@Twig/Exception/error.html.twig', ['status_code' => 500, 'status_text' => 'Internal Server Error', 'exception' => new \RuntimeException('secret technique')]);

        $this->assertStringContainsString('Une erreur est survenue.', $html);
        $this->assertStringNotContainsString('secret technique', $html);
        $this->assertStringNotContainsString('Internal Server Error', $html);
        // Autonome : ni feuille de style ni script externes, qui pourraient eux-mêmes échouer.
        $this->assertStringNotContainsString('<link', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('<html lang="fr">', $html);
    }
}
