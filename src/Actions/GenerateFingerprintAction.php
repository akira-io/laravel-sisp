<?php

declare(strict_types=1);

namespace Akira\Sisp\Actions;

use Akira\Sisp\Support\SispAmount;

final readonly class GenerateFingerprintAction
{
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
        return preg_replace('/^[\x00-\x20]+|[\x00-\x20]+$/', '', (string) $value) ?? '';
    }
}
