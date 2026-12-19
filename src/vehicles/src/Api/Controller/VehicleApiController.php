<?php

declare(strict_types=1);

namespace App\Api\Controller;

use App\Entity\Vehicle;
use App\Entity\VehicleSpecValue;
use App\Enum\PropulsionType;
use App\Enum\VehicleCategory;
use App\Repository\SpecAttributeRepository;
use App\Repository\VehicleRepository;
use App\Repository\VehicleSpecValueRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The read-only JSON API.
 *
 * Read-only in v1 on purpose: writes go through the forms, because the forms
 * carry the revision, the edit summary and the abuse controls. A write here
 * would be a second write path with none of those.
 *
 * Not localised. A machine reading `torque` wants the canonical figure and the
 * attribute's slug, not a label — the label is a rendering concern and lives
 * on the pages. The one locale-shaped field, `label`, is offered under both
 * languages at once rather than by URL.
 *
 * Field names, types and meanings are additive within v1: a field may be
 * added, never renamed or repurposed.
 *
 * Lives outside `src/Controller/` so the localised route import cannot reach
 * it: one API URL, not two that differ only in a prefix nothing here reads.
 */
final class VehicleApiController extends AbstractController
{
    private const string VERSION = 'v1';

    public function __construct(
        private readonly VehicleRepository $vehicles,
        private readonly VehicleSpecValueRepository $values,
        private readonly SpecAttributeRepository $attributes,
        private readonly RateLimiterFactoryInterface $apiLimiter,
    ) {
    }

    #[Route('/vehicles/api/v1', name: 'api_index', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $this->throttle($request);

        return $this->json([
            'version' => self::VERSION,
            'endpoints' => [
                'vehicles' => $this->generateUrl('api_vehicles'),
                'attributes' => $this->generateUrl('api_attributes'),
            ],
            'documentation' => 'Read-only. Writes go through the forms, which carry the revision and the abuse controls.',
        ]);
    }

    #[Route('/vehicles/api/v1/vehicles', name: 'api_vehicles', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $this->throttle($request);

        $category = VehicleCategory::tryFrom((string) $request->query->get('category', ''));
        $propulsion = PropulsionType::tryFrom((string) $request->query->get('propulsion', ''));
        $query = trim((string) $request->query->get('q', ''));

        $vehicles = $this->vehicles->findPublished(
            null,
            $category,
            $propulsion,
            '' === $query ? null : $query,
            limit: min(200, max(1, $request->query->getInt('limit', 100))),
            offset: max(0, $request->query->getInt('offset', 0)),
        );

        return $this->cacheable($request, [
            'version' => self::VERSION,
            'total' => $this->vehicles->countPublished(null, $category, $propulsion, '' === $query ? null : $query),
            'vehicles' => array_map($this->summary(...), $vehicles),
        ]);
    }

    #[Route(
        '/vehicles/api/v1/vehicles/{make}/{slug}',
        name: 'api_vehicle',
        requirements: ['make' => '[a-z0-9-]+', 'slug' => '[a-z0-9-]+'],
        methods: ['GET'],
    )]
    public function show(string $make, string $slug, Request $request): JsonResponse
    {
        $this->throttle($request);

        $vehicle = $this->vehicles->findByPath($make, $slug);

        if (null === $vehicle || !$vehicle->isPublished()) {
            throw new NotFoundHttpException();
        }

        $sources = [];
        $values = [];

        foreach ($this->values->findForVehicle($vehicle) as $value) {
            $values[] = $this->value($value);

            $source = $value->getSource();
            if (null !== $source && !isset($sources[$source->getId()])) {
                $sources[$source->getId()] = [
                    'id' => $source->getId(),
                    'kind' => $source->getKind()->value,
                    'title' => $source->getTitle(),
                    'publisher' => $source->getPublisher(),
                    'url' => $source->getUrl(),
                    'file_sha256' => $source->getFileSha256(),
                    'retrieved_at' => $source->getRetrievedAt()->format('Y-m-d'),
                ];
            }
        }

        return $this->cacheable($request, [
            'version' => self::VERSION,
            'vehicle' => $this->summary($vehicle) + [
                'variants' => array_map(
                    static fn ($v): array => ['slug' => $v->getSlug(), 'name' => $v->getName()],
                    $vehicle->getVariants()->toArray(),
                ),
                'values' => $values,
                'sources' => array_values($sources),
            ],
        ], $vehicle);
    }

    #[Route('/vehicles/api/v1/attributes', name: 'api_attributes', methods: ['GET'])]
    public function attributes(Request $request): JsonResponse
    {
        $this->throttle($request);

        $attributes = [];

        foreach ($this->attributes->findAllOrdered() as $attribute) {
            $attributes[] = [
                'slug' => $attribute->getSlug(),
                'group' => $attribute->getGroup()->getSlug(),
                'data_type' => $attribute->getDataType()->value,
                'canonical_unit' => $attribute->getCanonicalUnit(),
                'display_units' => [
                    'metric' => $attribute->getMetricUnit(),
                    'imperial' => $attribute->getImperialUnit(),
                ],
                'convention' => $attribute->getConvention()->value,
                'comparable' => $attribute->isComparable(),
                'filterable' => $attribute->isFilterable(),
                'range' => ['min' => $attribute->getMinCanonical(), 'max' => $attribute->getMaxCanonical()],
                'label' => [
                    'en' => $attribute->getTranslation('en')?->getLabel(),
                    'uk' => $attribute->getTranslation('uk')?->getLabel(),
                ],
            ];
        }

        return $this->cacheable($request, [
            'version' => self::VERSION,
            'attributes' => $attributes,
        ]);
    }

    /** @return array<string, mixed> */
    private function summary(Vehicle $vehicle): array
    {
        return [
            'make' => ['slug' => $vehicle->getMake()->getSlug(), 'name' => $vehicle->getMake()->getName()],
            'slug' => $vehicle->getSlug(),
            'name' => $vehicle->getName(),
            'model_year' => $vehicle->getModelYear(),
            'category' => $vehicle->getCategory()->value,
            'propulsion' => $vehicle->getPropulsion()->value,
            'revision' => $vehicle->getCurrentRevision()?->getId(),
            'updated_at' => $vehicle->getUpdatedAt()->format(\DateTimeInterface::ATOM),
            'url' => $this->generateUrl('vehicles_show', [
                'make' => $vehicle->getMake()->getSlug(),
                'slug' => $vehicle->getSlug(),
            ]),
        ];
    }

    /**
     * Everything a client needs to know what a number means: the canonical
     * figure and its unit, what the source actually printed, how it was
     * measured, and whether there is a value at all.
     *
     * @return array<string, mixed>
     */
    private function value(VehicleSpecValue $value): array
    {
        $attribute = $value->getAttribute();

        return [
            'attribute' => $attribute->getSlug(),
            'group' => $attribute->getGroup()->getSlug(),
            'variant' => $value->getVariant()?->getSlug(),
            'data_type' => $attribute->getDataType()->value,
            'unknown' => $value->isUnknown(),
            'canonical' => $value->getValueCanonical(),
            'canonical_unit' => $attribute->getCanonicalUnit(),
            'min' => $value->getValueMin(),
            'max' => $value->getValueMax(),
            'text' => $value->getValueText(),
            'boolean' => $value->getValueBool(),
            'ratio' => null === $value->getRatioNumerator()
                ? null
                : ['numerator' => $value->getRatioNumerator(), 'denominator' => $value->getRatioDenominator()],
            'original' => ['value' => $value->getValueOriginal(), 'unit' => $value->getUnitOriginal()],
            'convention' => $value->getConvention()->value,
            'note' => $value->getNote(),
            'source' => $value->getSource()?->getId(),
            'introduced_in_revision' => $value->getIntroducedInRevision()?->getId(),
        ];
    }

    /**
     * Public, validated, and invalidated by the vehicle's revision — the same
     * validator the pages use, so an edit reaches the API as promptly as it
     * reaches the page.
     *
     * @param array<string, mixed> $data
     */
    private function cacheable(Request $request, array $data, ?Vehicle $vehicle = null): JsonResponse
    {
        $response = $this->json($data);
        $response->setPublic();
        $response->setMaxAge(300);

        $revision = $vehicle?->getCurrentRevision();
        if (null !== $vehicle && null !== $revision) {
            $response->setEtag(hash('xxh128', 'api-'.$revision->validator()));
            $response->setLastModified($vehicle->getUpdatedAt());
            $response->isNotModified($request);
        }

        return $response;
    }

    private function throttle(Request $request): void
    {
        $limit = $this->apiLimiter->create($request->getClientIp() ?? 'unknown')->consume();

        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException($limit->getRetryAfter()->getTimestamp() - time());
        }
    }
}
