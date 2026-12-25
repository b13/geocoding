<?php

namespace B13\Geocoding\Service;

/*
 * This file is part of TYPO3 CMS-based extension "geocoding" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

use B13\Geocoding\Enum\DistanceUnit;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Expression\ExpressionBuilder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Calculate the radius between two addresses etc.
 */
class RadiusService
{
    /** earth radius in kilometers. */
    protected float $earthRadius = 6378.1;

    /**
     * calculates the distance between two coordinates.
     *
     * @param array $coordinates1 an associative array with "latitude" and "longitude"
     * @param array $coordinates2 an associative array with "latitude" and "longitude"
     * @param DistanceUnit $unit the unit of the returned distance
     */
    public function getDistance(array $coordinates1, array $coordinates2, DistanceUnit $unit = DistanceUnit::Kilometers): float
    {
        // formula taken from here: http://snipplr.com/view.php?codeview&id=2531
        $pi80 = M_PI / 180;
        $lat1 = $coordinates1['latitude'] * $pi80;
        $lng1 = $coordinates1['longitude'] * $pi80;
        $lat2 = $coordinates2['latitude'] * $pi80;
        $lng2 = $coordinates2['longitude'] * $pi80;

        $distanceLatitude = $lat2 - $lat1;
        $distanceLongitude = $lng2 - $lng1;
        $a = sin($distanceLatitude / 2) * sin($distanceLatitude / 2) + cos($lat1) * cos($lat2) * sin($distanceLongitude / 2) * sin($distanceLongitude / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return $unit->fromKilometers($this->earthRadius) * $c;
    }

    /**
     * fetches all records within a certain radius of given coordinates
     * see http://spinczyk.net/blog/2009/10/04/radius-search-with-google-maps-and-mysql/.
     *
     * @param array $coordinates an associative array with "latitude" and "longitude" keys
     * @param int $maxDistance the radius in the given unit
     * @param string $tableName the DB table that should be queried
     * @param string $latitudeField the DB field that holds the latitude coordinates
     * @param string $longitudeField the DB field that holds the longitude coordinates
     * @param string $additionalFields additional fields to be selected from the table (uid is always selected)
     * @param DistanceUnit $unit the unit of the radius and of the returned "distance"
     */
    public function findAllDatabaseRecordsInRadius(
        array $coordinates,
        int $maxDistance = 250,
        string $tableName = 'pages',
        string $latitudeField = 'latitude',
        string $longitudeField = 'longitude',
        string $additionalFields = '',
        DistanceUnit $unit = DistanceUnit::Kilometers
    ): array {
        $fields = GeneralUtility::trimExplode(',', 'uid,' . $additionalFields, true);
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable($tableName);

        $latitude = (float)$coordinates['latitude'];
        $longitude = (float)$coordinates['longitude'];
        $quotedLatitude = $queryBuilder->quoteIdentifier($latitudeField);
        $quotedLongitude = $queryBuilder->quoteIdentifier($longitudeField);
        $sinLatitude = 'SIN(RADIANS(' . $quotedLatitude . ' - (' . $latitude . ')) / 2)';
        $sinLongitude = 'SIN(RADIANS(' . $quotedLongitude . ' - (' . $longitude . ')) / 2)';

        // haversine formula: ACOS() returns NULL for some records at the exact search position
        $distanceSqlCalc = '2 * ASIN(SQRT(' . $sinLatitude . ' * ' . $sinLatitude
            . ' + COS(RADIANS(' . $latitude . ')) * COS(RADIANS(' . $quotedLatitude . ')) * ' . $sinLongitude . ' * ' . $sinLongitude
            . ')) * ' . $unit->fromKilometers($this->earthRadius);

        return $queryBuilder
            ->select(...$fields)
            ->addSelectLiteral(
                $distanceSqlCalc . ' AS `distance`'
            )
            ->from($tableName)
            ->where(
                $queryBuilder->expr()->comparison($distanceSqlCalc, ExpressionBuilder::LT, $maxDistance)
            )
            ->orderBy('distance')
            ->executeQuery()
            ->fetchAllAssociative();
    }
}
