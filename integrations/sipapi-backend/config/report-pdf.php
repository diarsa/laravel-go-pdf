<?php

return [
    'courier_new_path' => env('INVOICE_COURIER_NEW_PATH', PHP_OS_FAMILY === 'Darwin'
        ? '/System/Library/Fonts/Supplemental'
        : public_path('fonts/courier-new')),
];
