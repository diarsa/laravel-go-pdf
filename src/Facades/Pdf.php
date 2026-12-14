<?php

namespace GoPdf\Facades;

use GoPdf\PdfFactory;
use Illuminate\Support\Facades\Facade;

/** @mixin PdfFactory */
class Pdf extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PdfFactory::class;
    }
}
