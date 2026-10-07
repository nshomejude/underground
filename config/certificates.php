<?php

return [
    // Disk for issued certificate PDFs (keep it private). Empty = filesystems.documents_disk.
    'disk' => env('CERTIFICATES_DISK'),

    // Key for the application-level signature (HMAC-SHA256 of each PDF's SHA-256).
    // Empty = hashes are stored unsigned. Changing it invalidates earlier signatures.
    'signing_key' => env('CERTIFICATE_SIGNING_KEY', ''),
];
