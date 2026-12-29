<?php

namespace App\Ark\Operations\Documents;

use RuntimeException;

final class PdfGenerationBusy extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Another PDF is still being generated. Try again in a moment.');
    }
}
