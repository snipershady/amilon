<?php

declare(strict_types=1);

/*
 * Copyright (C) 2026  Stefano Perrini <perrini.stefano@gmail.com> aka La Matrigna
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; version 2 of the License.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin Street, Fifth Floor,
 * Boston, MA 02110-1301 USA.
 */

namespace Amilon\Dto\Response;

/**
 * One denomination (variant) offered by a {@see MerchantDenominationsDto}.
 *
 * V2 replaced the per-value "product" of V1 with a denomination attached to a
 * merchant, so a single `code` (the merchant/retailer id) covers a whole span of
 * face values. Which of the three shapes the migration guide describes this
 * denomination is in can be read from the predicates:
 *
 *  - {@see self::isFixed()} — a discrete face value: `range*`/`step` are `null`
 *    and `prices` holds exactly one entry (a merchant with fixed denominations
 *    exposes several of these `DenominationDto`s).
 *  - {@see self::isVariable()} — a free span: `rangeMin`/`rangeMax`/`step` are
 *    set, `prices` is empty, and every multiple of `step` within the range is a
 *    valid face value.
 *  - {@see self::hasContractPriceOverride()} — a fixed set fixed by the contract:
 *    `range*`/`step` are `null` and `prices` holds one or more explicit entries.
 *
 * A flat, version-shared projection of an entry in the `Denominations` array.
 * Behaviour beyond those pure predicates — plus {@see self::rejectionReasonFor()},
 * itself a pure function of the same three shapes — is absent;
 * {@see \Amilon\Api\V2\Catalog\DenominationMapper} produces it from the raw API
 * row (dates through {@see \Amilon\Support\DateParser}, so an absent or
 * unparseable `ActivationDate` is `null`).
 *
 * @author Stefano Perrini <perrini.stefano@gmail.com> aka La Matrigna
 */
final readonly class DenominationDto
{
    /**
     * Float tolerance for price/range/step comparisons — API amounts carry at
     * most a few decimal places, so this absorbs float representation drift
     * without letting a genuinely off-step or out-of-range price through.
     */
    private const float PRICE_TOLERANCE = 0.0001;

    /**
     * The `image*` fields are the denomination-specific artwork sizes the
     * `denominations/complete` endpoint adds; they are empty strings for the
     * plain `denominations` listing, which does not carry them.
     *
     * @param list<DenominationPriceDto> $prices
     */
    public function __construct(
        public string $code,
        public ?\DateTimeImmutable $activationDate,
        public string $imageUrl,
        public ?float $rangeMin,
        public ?float $rangeMax,
        public ?float $step,
        public ?float $discountValue,
        public array $prices,
        public string $image136x86 = '',
        public string $image461x292 = '',
        public string $image200x200 = '',
        public string $image300x190 = '',
        public string $image560x292 = '',
    ) {
    }

    /**
     * Whether this denomination spans a free range (min/max/step set, no explicit
     * price list): any multiple of {@see self::$step} between {@see self::$rangeMin}
     * and {@see self::$rangeMax} is orderable.
     */
    public function isVariable(): bool
    {
        return !in_array(needle: null, haystack: [$this->rangeMin, $this->rangeMax, $this->step], strict: true);
    }

    /**
     * Whether this denomination is a single discrete face value: no range and
     * exactly one price.
     */
    public function isFixed(): bool
    {
        return !$this->isVariable() && 1 === count($this->prices);
    }

    /**
     * Whether the contract pins this (otherwise variable) merchant to an explicit
     * set of face values: no range, two or more prices.
     */
    public function hasContractPriceOverride(): bool
    {
        return !$this->isVariable() && count($this->prices) > 1;
    }

    /**
     * Why $price cannot be ordered against this denomination, or `null` when it
     * can. Applies the rule matching the shape the migration guide describes:
     *
     *  - {@see self::isFixed()} / {@see self::hasContractPriceOverride()} — $price
     *    must equal (within {@see self::PRICE_TOLERANCE}) one of {@see self::$prices}.
     *  - {@see self::isVariable()} — $price must fall within
     *    [{@see self::$rangeMin}, {@see self::$rangeMax}] and be reachable from
     *    `rangeMin` in whole multiples of {@see self::$step}.
     *
     * @return non-empty-string|null
     */
    public function rejectionReasonFor(float $price): ?string
    {
        return $this->isVariable()
            ? $this->rejectionReasonForVariableRange($price)
            : $this->rejectionReasonForListedPrice($price);
    }

    /**
     * @return non-empty-string|null
     */
    private function rejectionReasonForListedPrice(float $price): ?string
    {
        foreach ($this->prices as $priceEntry) {
            if (abs($priceEntry->price - $price) < self::PRICE_TOLERANCE) {
                return null;
            }
        }

        return sprintf(
            'price %s is not orderable for denomination "%s": allowed price(s) are %s',
            self::formatPrice($price),
            $this->code,
            implode(', ', array_map(
                static fn (DenominationPriceDto $denominationPriceDto): string => self::formatPrice($denominationPriceDto->price),
                $this->prices,
            )),
        );
    }

    /**
     * @return non-empty-string|null
     */
    private function rejectionReasonForVariableRange(float $price): ?string
    {
        $rangeMin = $this->rangeMin;
        $rangeMax = $this->rangeMax;
        $step = $this->step;

        if (in_array(needle: null, haystack: [$rangeMin, $rangeMax, $step], strict: true)) {
            return null;
        }

        if ($price < $rangeMin - self::PRICE_TOLERANCE || $price > $rangeMax + self::PRICE_TOLERANCE) {
            return sprintf(
                'price %s is out of range for denomination "%s": must be between %s and %s',
                self::formatPrice($price),
                $this->code,
                self::formatPrice($rangeMin),
                self::formatPrice($rangeMax),
            );
        }

        if ($step <= self::PRICE_TOLERANCE) {
            return null;
        }

        $steps = ($price - $rangeMin) / $step;

        if (abs($steps - round($steps)) > self::PRICE_TOLERANCE) {
            return sprintf(
                'price %s does not align with the step of %s for denomination "%s" (starting at %s)',
                self::formatPrice($price),
                self::formatPrice($step),
                $this->code,
                self::formatPrice($rangeMin),
            );
        }

        return null;
    }

    private static function formatPrice(float $price): string
    {
        return rtrim(rtrim(number_format($price, 4, '.', ''), '0'), '.');
    }
}
