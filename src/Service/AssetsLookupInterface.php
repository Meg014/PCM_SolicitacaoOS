<?php
declare(strict_types=1);

namespace App\Service;

interface AssetsLookupInterface
{
    public function search(string $term, bool $withCostCenter = false): array;

    public function find(string $code, string $branch): ?array;
}
