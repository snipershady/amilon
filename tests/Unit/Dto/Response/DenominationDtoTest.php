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

namespace Amilon\Tests\Unit\Dto\Response;

use Amilon\Dto\Response\DenominationDto;
use Amilon\Dto\Response\DenominationPriceDto;
use Amilon\Tests\AbstractTestCase;

/**
 * {@see DenominationDto::rejectionReasonFor()} against the three shapes the
 * migration guide describes.
 *
 * @author Stefano Perrini <perrini.stefano@gmail.com> aka La Matrigna
 */
final class DenominationDtoTest extends AbstractTestCase
{
    public function testFixedDenominationAcceptsItsOnePrice(): void
    {
        $denomination = $this->fixed(70.0);

        $this->assertNull($denomination->rejectionReasonFor(70.0));
    }

    public function testFixedDenominationRejectsAnyOtherPrice(): void
    {
        $denomination = $this->fixed(70.0);

        $reason = $denomination->rejectionReasonFor(65.0);

        $this->assertNotNull($reason);
        $this->assertStringContainsString('70', $reason);
    }

    public function testContractOverrideAcceptsAnyListedPrice(): void
    {
        $denomination = $this->override([5.0, 10.0, 25.0]);

        $this->assertNull($denomination->rejectionReasonFor(5.0));
        $this->assertNull($denomination->rejectionReasonFor(10.0));
        $this->assertNull($denomination->rejectionReasonFor(25.0));
    }

    public function testContractOverrideRejectsAPriceNotInTheList(): void
    {
        $denomination = $this->override([5.0, 10.0, 25.0]);

        $reason = $denomination->rejectionReasonFor(15.0);

        $this->assertNotNull($reason);
        $this->assertStringContainsString('5', $reason);
        $this->assertStringContainsString('10', $reason);
        $this->assertStringContainsString('25', $reason);
    }

    public function testVariableDenominationAcceptsAPriceOnStep(): void
    {
        $denomination = $this->variable(rangeMin: 5.0, rangeMax: 500.0, step: 5.0);

        $this->assertNull($denomination->rejectionReasonFor(5.0));
        $this->assertNull($denomination->rejectionReasonFor(250.0));
        $this->assertNull($denomination->rejectionReasonFor(500.0));
    }

    public function testVariableDenominationRejectsBelowRangeMin(): void
    {
        $denomination = $this->variable(rangeMin: 5.0, rangeMax: 500.0, step: 5.0);

        $reason = $denomination->rejectionReasonFor(1.0);

        $this->assertNotNull($reason);
        $this->assertStringContainsString('out of range', $reason);
    }

    public function testVariableDenominationRejectsAboveRangeMax(): void
    {
        $denomination = $this->variable(rangeMin: 5.0, rangeMax: 500.0, step: 5.0);

        $reason = $denomination->rejectionReasonFor(501.0);

        $this->assertNotNull($reason);
        $this->assertStringContainsString('out of range', $reason);
    }

    public function testVariableDenominationRejectsAPriceOffStep(): void
    {
        $denomination = $this->variable(rangeMin: 5.0, rangeMax: 500.0, step: 5.0);

        $reason = $denomination->rejectionReasonFor(7.0);

        $this->assertNotNull($reason);
        $this->assertStringContainsString('step', $reason);
    }

    public function testVariableDenominationToleratesFloatDrift(): void
    {
        $denomination = $this->variable(rangeMin: 0.1, rangeMax: 100.0, step: 0.1);

        // 0.1 + 0.1 + 0.1 !== 0.3 in float arithmetic; the tolerance must absorb it.
        $this->assertNull($denomination->rejectionReasonFor(0.1 + 0.1 + 0.1));
    }

    /**
     * @param list<float> $prices
     */
    private function override(array $prices): DenominationDto
    {
        return new DenominationDto(
            code: 'M-3',
            activationDate: null,
            imageUrl: '',
            rangeMin: null,
            rangeMax: null,
            step: null,
            discountValue: null,
            prices: array_map(
                static fn (float $price): DenominationPriceDto => new DenominationPriceDto($price, $price),
                $prices,
            ),
        );
    }

    private function fixed(float $price): DenominationDto
    {
        return $this->override([$price]);
    }

    private function variable(float $rangeMin, float $rangeMax, float $step): DenominationDto
    {
        return new DenominationDto(
            code: 'M-2',
            activationDate: null,
            imageUrl: '',
            rangeMin: $rangeMin,
            rangeMax: $rangeMax,
            step: $step,
            discountValue: null,
            prices: [],
        );
    }
}
