<?php

declare(strict_types=1);

namespace B13\Geocoding\Enum;

/*
 * This file is part of TYPO3 CMS-based extension "geocoding" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

enum DistanceUnit: string
{
    case Kilometers = 'km';
    case Miles = 'mi';

    public function fromKilometers(float $kilometers): float
    {
        return match ($this) {
            self::Kilometers => $kilometers,
            self::Miles => $kilometers / 1.609344,
        };
    }
}
