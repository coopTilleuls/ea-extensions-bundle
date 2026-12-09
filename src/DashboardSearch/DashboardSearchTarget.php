<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\DashboardSearch;

final readonly class DashboardSearchTarget
{
    /**
     * @param string               $key                identifies the target in the search URL
     * @param string               $label              translation key or text, shown as "In: <label>"
     * @param class-string         $crudControllerFqcn
     * @param array<string, mixed> $queryParameters    added to the index URL, e.g. default filters or a menu item tag
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $crudControllerFqcn,
        public array $queryParameters = [],
    ) {
    }
}
