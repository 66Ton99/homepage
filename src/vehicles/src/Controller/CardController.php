<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Vehicle;
use App\Repository\VehicleRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The 1200×630 social card for one vehicle.
 *
 * Generated rather than committed, because there is one per vehicle and the
 * text on it changes when the vehicle is renamed. The static site's four cards
 * stay exactly as they are: `make_og.php` is not in CI, its PNGs are
 * committed, and nothing here touches them.
 *
 * Drawn, not photographed. No manufacturer image can be published without
 * written permission, so the card is the site's own typography on the site's
 * own background — the vehicle's name, its manufacturer and the site name,
 * which is exactly what a preview has to show.
 */
final class CardController extends AbstractController
{
    private const int WIDTH = 1200;
    private const int HEIGHT = 630;

    public function __construct(
        private readonly VehicleRepository $vehicles,
        private readonly string $fontPath,
    ) {
    }

    #[Route(
        '/vehicles/{make}/{slug}/card.png',
        name: 'vehicles_card',
        requirements: ['make' => '[a-z0-9-]+', 'slug' => '[a-z0-9-]+'],
        methods: ['GET'],
    )]
    public function card(string $make, string $slug, Request $request): Response
    {
        $vehicle = $this->vehicles->findByPath($make, $slug);

        if (null === $vehicle || !$vehicle->isPublished()) {
            throw new NotFoundHttpException();
        }

        $response = new Response();
        $response->headers->set('Content-Type', 'image/png');
        $response->setPublic();
        $response->setMaxAge(86400);

        $revision = $vehicle->getCurrentRevision();
        if (null !== $revision) {
            $response->setEtag(hash('xxh128', 'card-'.$revision->validator()));

            if ($response->isNotModified($request)) {
                return $response;
            }
        }

        $response->setContent($this->draw($vehicle));

        return $response;
    }

    private function draw(Vehicle $vehicle): string
    {
        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        \assert(false !== $image);

        // The tool-page palette, the same tokens the pages use.
        $background = self::colour($image, '#0d0e0e');
        $line = self::colour($image, '#7d7466');
        $faint = self::colour($image, '#2a2724');
        $muted = self::colour($image, '#a69e92');
        $accent = self::colour($image, '#ebe4d2');

        imagefilledrectangle($image, 0, 0, self::WIDTH, self::HEIGHT, $background);

        // The same 54px grid the pages carry behind their content.
        for ($x = 0; $x < self::WIDTH; $x += 54) {
            imageline($image, $x, 0, $x, self::HEIGHT, $faint);
        }
        for ($y = 0; $y < self::HEIGHT; $y += 54) {
            imageline($image, 0, $y, self::WIDTH, $y, $faint);
        }

        imagefilledrectangle($image, 0, self::HEIGHT - 6, self::WIDTH, self::HEIGHT, $line);

        $year = $vehicle->getModelYear();
        $eyebrow = mb_strtoupper($vehicle->getMake()->getName(), 'UTF-8');
        $title = $vehicle->getName().(null === $year ? '' : ' '.$year);

        if (is_file($this->fontPath)) {
            $this->text($image, $eyebrow, 26, 80, 190, $muted);
            $this->text($image, $title, 84, 80, 320, $accent);
            $this->text($image, '66ton99.org.ua / vehicles', 24, 80, self::HEIGHT - 70, $muted);
        } else {
            // No TrueType font on this host. GD's bitmap font is ugly, and an
            // ugly card is still better than a broken image in a preview.
            imagestring($image, 5, 80, 180, $eyebrow, $muted);
            imagestring($image, 5, 80, 300, $title, $accent);
            imagestring($image, 5, 80, self::HEIGHT - 80, '66ton99.org.ua / vehicles', $muted);
        }

        ob_start();
        imagepng($image);

        // No imagedestroy(): a GdImage has been an object since PHP 8.0 and
        // frees itself, and calling it is deprecated as of 8.5.
        return (string) ob_get_clean();
    }

    private function text(\GdImage $image, string $text, int $size, int $x, int $y, int $colour): void
    {
        // GD sizes text in points at 96 dpi where this layout is written in
        // pixels — the same conversion make_og.php carries for the same reason.
        imagettftext($image, $size * 72 / 96, 0, $x, $y, $colour, $this->fontPath, $text);
    }

    private static function colour(\GdImage $image, string $hex): int
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x') ?? [0, 0, 0];

        return (int) imagecolorallocate($image, (int) $r, (int) $g, (int) $b);
    }
}
