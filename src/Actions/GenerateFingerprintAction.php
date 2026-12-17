<?php

declare(strict_types=1);

namespace Akira\Sisp\Actions;

use Akira\Sisp\Support\SispAmount;

final readonly class GenerateFingerprintAction
{
    private const string JAVA_TRIMMED_CHARACTERS = "\x00\x01\x02\x03\x04\x05\x06\x07\x08\x09\x0A\x0B\x0C\x0D\x0E\x0F\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1A\x1B\x1C\x1D\x1E\x1F\x20";

    public function __construct(private PostAutCode $postAutCode) {}

    public function handle(array $data): string
    {
        $content = $this->buildFingerprintContent($data);

        return base64_encode(hash('sha512', $content, true));
    }

    private function buildFingerprintContent(array $data): string
    {
        $parsedAmount = SispAmount::toThousandths($data['amount']);

        return $this->postAutCode->handle()
            .($data['timeStamp'] ?? '')
            .$parsedAmount
            .($data['merchantRef'] ?? '')
            .($data['merchantSession'] ?? '')
            .($data['posID'] ?? '')
            .($data['currency'] ?? '')
            .($data['transactionCode'] ?? '')
            .$this->asSispLong($data['entityCode'] ?? null)
            .$this->asSispLong($data['referenceNumber'] ?? null)
            .$this->javaTrim($data['token'] ?? null);
    }

    private function asSispLong(int|string|null $value): string
    {
        $trimmed = $this->javaTrim($value);

        if (preg_match('/^([+-]?)(\d+)$/', $trimmed, $matches) !== 1) {
            return $trimmed;
        }

        $digits = mb_ltrim($matches[2], '0');

        if ($digits === '') {
            return '0';
        }

        return $matches[1] === '-' ? '-'.$digits : $digits;
    }

    private function javaTrim(int|string|null $value): string
    {
        return mb_trim((string) $value, self::JAVA_TRIMMED_CHARACTERS);
    }
}
