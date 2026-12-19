<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\MakeRepository;
use App\Repository\VehicleRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The wiki's own sitemap, referenced from the site's.
 *
 * Only published vehicles, only pages worth landing on. Edit, login, account,
 * history and diff URLs are absent here and disallowed in robots.txt: a
 * crawler that follows every diff walks a combinatorial explosion of pages
 * that answer nothing a search result should lead to.
 */
final class SitemapController extends AbstractController
{
    private const array LOCALES = ['en', 'uk'];

    public function __construct(
        private readonly VehicleRepository $vehicles,
        private readonly MakeRepository $makes,
    ) {
    }

    #[Route('/vehicles/sitemap.xml', name: 'vehicles_sitemap', priority: 20, methods: ['GET'], defaults: ['_format' => 'xml'])]
    public function sitemap(): Response
    {
        $urls = [];

        foreach (self::LOCALES as $locale) {
            $urls[] = $this->entry('vehicles_index', ['_locale' => $locale], 'daily', '0.8');
            $urls[] = $this->entry('vehicles_irc_top', ['_locale' => $locale], 'weekly', '0.9');
        }

        foreach ($this->makes->findWithPublishedCounts() as $row) {
            foreach (self::LOCALES as $locale) {
                $urls[] = $this->entry(
                    'vehicles_make',
                    ['make' => $row['make']->getSlug(), '_locale' => $locale],
                    'weekly',
                    '0.6',
                );
            }
        }

        foreach ($this->vehicles->findAllPublished() as $vehicle) {
            foreach (self::LOCALES as $locale) {
                $urls[] = $this->entry(
                    'vehicles_show',
                    ['make' => $vehicle->getMake()->getSlug(), 'slug' => $vehicle->getSlug(), '_locale' => $locale],
                    'weekly',
                    '1.0',
                    $vehicle->getUpdatedAt(),
                );
            }
        }

        $response = $this->render('sitemap.xml.twig', ['urls' => $urls]);
        $response->headers->set('Content-Type', 'application/xml; charset=UTF-8');
        $response->setPublic();
        $response->setMaxAge(3600);

        return $response;
    }

    /**
     * One entry, with its `hreflang` alternates. Both locales point at each
     * other and at `x-default`, which is English.
     *
     * @param array<string, string> $parameters
     *
     * @return array{loc: string, changefreq: string, priority: string, lastmod: string|null, alternates: array<string, string>}
     */
    private function entry(
        string $route,
        array $parameters,
        string $changefreq,
        string $priority,
        ?\DateTimeImmutable $lastmod = null,
    ): array {
        $alternates = [];
        foreach (self::LOCALES as $locale) {
            $alternates[$locale] = $this->generateUrl(
                $route,
                [...$parameters, '_locale' => $locale],
                UrlGeneratorInterface::ABSOLUTE_URL,
            );
        }
        $alternates['x-default'] = $alternates['en'];

        return [
            'loc' => $this->generateUrl($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL),
            'changefreq' => $changefreq,
            'priority' => $priority,
            'lastmod' => $lastmod?->format('Y-m-d'),
            'alternates' => $alternates,
        ];
    }
}
