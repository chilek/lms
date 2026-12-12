<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2026 LMS Developers
 *
 *  Please, see the doc/AUTHORS for more information about authors!
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License Version 2 as
 *  published by the Free Software Foundation.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program; if not, write to the Free Software
 *  Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA 02111-1307,
 *  USA.
 */

namespace Lms\Payments;

final class CostTypeFilter
{
    public const ASSIGNMENTS = 'assignments';
    public const VOIP_CDR = 'voip-cdr';
    public const FIXED = 'fixed';

    private const TYPES = [self::ASSIGNMENTS, self::VOIP_CDR, self::FIXED];
    private const CUSTOMER_FILTERS = [
        'customerid', 'division', 'customergroups', 'customer-status', 'tariff-tags',
    ];

    private function __construct(private array $types)
    {
    }

    private static function parseList(array $options, string $name): ?array
    {
        if (!array_key_exists($name, $options)) {
            return null;
        }
        if (!is_string($options[$name])) {
            throw new \InvalidArgumentException("--$name requires one comma-separated list.");
        }

        $types = [];
        foreach (explode(',', $options[$name]) as $value) {
            $type = trim($value);
            if (!in_array($type, self::TYPES, true)) {
                throw new \InvalidArgumentException(
                    "Invalid cost type in --$name; expected: " . implode(', ', self::TYPES) . '.'
                );
            }
            $types[] = $type;
        }

        return array_values(array_unique($types));
    }

    public static function fromOptions(array $options): self
    {
        $only = self::parseList($options, 'only-cost-types');
        $skip = self::parseList($options, 'skip-cost-types') ?? [];

        if ($only !== null && array_intersect($only, $skip)) {
            throw new \InvalidArgumentException('Cannot both include and skip the same cost type.');
        }
        $types = array_values(array_diff($only ?? self::TYPES, $skip));
        if (!$types) {
            throw new \InvalidArgumentException('At least one cost type must be selected.');
        }

        $filter = new self($types);
        if ($filter->fixedCostsOnly() && array_intersect(self::CUSTOMER_FILTERS, array_keys($options))) {
            throw new \InvalidArgumentException('Fixed-costs-only billing cannot be combined with customer, division or tariff filters.');
        }

        return $filter;
    }

    public function includes(string $type): bool
    {
        return in_array($type, $this->types, true);
    }

    public function fixedCostsOnly(): bool
    {
        return $this->types === [self::FIXED];
    }

    // Fixed costs are global; a mixed run must not post them for a customer subset.
    public function includesFixedCosts(bool $unfilteredCustomers): bool
    {
        return $this->includes(self::FIXED) && ($this->fixedCostsOnly() || $unfilteredCustomers);
    }

    // General corrections, assignment retention and package renewal belong to assignment billing.
    public function allowsAssignmentMaintenance(): bool
    {
        return $this->includes(self::ASSIGNMENTS);
    }

    // Preserve number-to-assignment links when CDRs will be settled separately.
    public function preservesVoipAssignments(): bool
    {
        return $this->includes(self::ASSIGNMENTS) && !$this->includes(self::VOIP_CDR);
    }
}
