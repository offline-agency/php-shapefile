<?php

/**
 * PHP Shapefile - PHP library to read and write ESRI Shapefiles, compatible with WKT and GeoJSON
 *
 * @package Shapefile
 * @author  Gaspare Sganga
 * @author  Offline Agency (fork maintainer)
 * @license MIT
 * @link    https://github.com/offline-agency/php-shapefile
 */

namespace Shapefile;

/**
 * Exception thrown by this library.
 */
class ShapefileException extends \Exception
{
    /**
     * @var string      Error type that raised the exception.
     */
    private string $error_type;

    /**
     * @var string      Additional information about the error.
     */
    private string $details;


    /**
     * Constructor
     *
     * @param   string  $error_type     Error type (one of the Shapefile::ERR_* constants).
     * @param   string  $details        Optional information about the error.
     */
    public function __construct($error_type, $details = '')
    {
        $this->error_type   = $error_type;
        $this->details      = $details;

        $constant   = Shapefile::class . '::' . $error_type . '_MESSAGE';
        $message    = defined($constant) ? constant($constant) : Shapefile::ERR_UNDEFINED_MESSAGE;
        parent::__construct(is_string($message) ? $message : Shapefile::ERR_UNDEFINED_MESSAGE, 0, null);
    }

    /**
     * Gets internal error type.
     *
     * @return  string
     */
    public function getErrorType()
    {
        return $this->error_type;
    }

    /**
     * Gets error details.
     *
     * @return  string
     */
    public function getDetails()
    {
        return $this->details;
    }
}
