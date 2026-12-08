<?php

namespace App\Exceptions;

use Exception;

/**
 * Batch No tidak bisa ditentukan untuk baris POS Invoice
 * (stok batch kurang, warehouse default kosong, dsb.).
 */
class ErpBatchException extends Exception
{
}
