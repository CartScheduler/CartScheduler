<?php

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class EmailSendPreviewRecipientData extends Data
{
    public function __construct(
        public string $name,
        public string $email,
        public int $assignment_count,
    ) {}
}
