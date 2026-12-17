<?php

declare(strict_types=1);

use Akira\Sisp\Actions\GenerateFingerprintAction;
use Akira\Sisp\Actions\PostAutCode;
use Akira\Sisp\Facades\Sisp;
use Akira\Sisp\ValueObjects\PaymentRequestData;

beforeEach(function (): void {
    $this->action = resolve(GenerateFingerprintAction::class);
});

it('generates the known SISP request fingerprint vector', function (): void {
    $data = [
        'timeStamp' => '2024-01-15 14:30:00',
        'amount' => 100.50,
        'merchantRef' => 'test-ref-123',
        'merchantSession' => 'test-session-456',
        'posID' => 'POS-001',
        'currency' => 'AOA',
        'transactionCode' => 'PURCHASE',
    ];

    $fingerprint = $this->action->handle($data);

    expect($fingerprint)->toBe('xoYJjgMu1BZN/pZHxIj2GL9gyulZjByJ/moOMc6iDd/N962z6GYHGqZfnIQKoxfxpUiM79NvA6WrasgecGAqJg==');
});

it('amount is converted to integer thousandths', function (): void {
    $data1 = [
        'timeStamp' => '2024-01-15 14:30:00',
        'amount' => 100.50,
        'merchantRef' => 'test-ref-123',
        'merchantSession' => 'test-session-456',
        'posID' => 'POS-001',
        'currency' => 'AOA',
        'transactionCode' => 'PURCHASE',
    ];

    $data2 = [
        'timeStamp' => '2024-01-15 14:30:00',
        'amount' => 100.50,
        'merchantRef' => 'test-ref-123',
        'merchantSession' => 'test-session-456',
        'posID' => 'POS-001',
        'currency' => 'AOA',
        'transactionCode' => 'PURCHASE',
    ];

    $fingerprint1 = $this->action->handle($data1);
    $fingerprint2 = $this->action->handle($data2);

    expect($fingerprint1)->toBe($fingerprint2);
});

it('normalizes decimal amounts to SISP thousandths before fingerprinting', function (): void {
    $fingerprintData = [
        'timeStamp' => '2024-01-15 14:30:00',
        'amount' => 8.03,
        'merchantRef' => 'test-ref-803',
        'merchantSession' => 'test-session-803',
        'posID' => 'POS-001',
        'currency' => 'AOA',
        'transactionCode' => 'PURCHASE',
    ];

    $fingerprint = $this->action->handle($fingerprintData);

    expect($fingerprint)->toBe('Yr0dM+VllFj8HUK9HdwOkS5Cwd2iPdJ5FSweuVnYttxnuYXP88c0ijnxy5iKQp3eF32NKCVJF7lovl4Xug3YnA==');
});

it('different amounts generate different fingerprints', function (): void {
    $data1 = [
        'timeStamp' => '2024-01-15 14:30:00',
        'amount' => 100.50,
        'merchantRef' => 'test-ref-123',
        'merchantSession' => 'test-session-456',
        'posID' => 'POS-001',
        'currency' => 'AOA',
        'transactionCode' => 'PURCHASE',
    ];

    $data2 = [
        'timeStamp' => '2024-01-15 14:30:00',
        'amount' => 200.75,
        'merchantRef' => 'test-ref-123',
        'merchantSession' => 'test-session-456',
        'posID' => 'POS-001',
        'currency' => 'AOA',
        'transactionCode' => 'PURCHASE',
    ];

    $fingerprint1 = $this->action->handle($data1);
    $fingerprint2 = $this->action->handle($data2);

    expect($fingerprint1)->not->toBe($fingerprint2);
});

function requestFingerprintOf(string $content): string
{
    return base64_encode(hash('sha512', $content, true));
}

function requestFingerprintHead(string $transactionCode): string
{
    return resolve(PostAutCode::class)->handle()
        .'2026-12-17 09:00:00'
        .'250750'
        .'R20261217090000'
        .'S20261217090000'
        .config('sisp.posID')
        .'132'
        .$transactionCode;
}

function requestFingerprintData(array $overrides = []): array
{
    return [
        'timeStamp' => '2026-12-17 09:00:00',
        'amount' => '250.75',
        'merchantRef' => 'R20261217090000',
        'merchantSession' => 'S20261217090000',
        'posID' => config('sisp.posID'),
        'currency' => '132',
        'transactionCode' => '1',
        ...$overrides,
    ];
}

it('signs a purchase without entity code or reference number exactly as before', function (): void {
    $fingerprint = $this->action->handle(requestFingerprintData([
        'entityCode' => '',
        'referenceNumber' => '',
    ]));

    expect($fingerprint)->toBe(requestFingerprintOf(requestFingerprintHead('1')));
});

it('appends the entity code and the reference number of a service payment without leading zeros', function (): void {
    $fingerprint = $this->action->handle(requestFingerprintData([
        'transactionCode' => '2',
        'entityCode' => '00101',
        'referenceNumber' => '000012345',
    ]));

    expect($fingerprint)->toBe(requestFingerprintOf(requestFingerprintHead('2').'101'.'12345'));
});

it('appends the entity code and the phone number of a recharge without its plus sign', function (): void {
    $fingerprint = $this->action->handle(requestFingerprintData([
        'transactionCode' => '3',
        'entityCode' => '00003',
        'referenceNumber' => '+2389912345',
    ]));

    expect($fingerprint)->toBe(requestFingerprintOf(requestFingerprintHead('3').'3'.'2389912345'));
});

it('signs the entity code as SISP parses it', function (string $entityCode, string $signed): void {
    $fingerprint = $this->action->handle(requestFingerprintData([
        'transactionCode' => '2',
        'entityCode' => $entityCode,
    ]));

    expect($fingerprint)->toBe(requestFingerprintOf(requestFingerprintHead('2').$signed));
})->with([
    'leading zeros' => ['00001', '1'],
    'trailing zeros kept' => ['00100', '100'],
    'no leading zeros' => ['10001', '10001'],
    'only zeros' => ['00000', '0'],
    'surrounding spaces' => [' 00042 ', '42'],
    'plus sign' => ['+007', '7'],
    'negative value' => ['-0007', '-7'],
    'negative zero' => ['-000', '0'],
    'beyond the integer range' => ['000123456789012345678901234567890', '123456789012345678901234567890'],
    'not an integer' => [' 12A ', '12A'],
]);

it('leaves a blank entity code or reference number out of the fingerprint', function (?string $blank): void {
    $fingerprint = $this->action->handle(requestFingerprintData([
        'transactionCode' => '2',
        'entityCode' => $blank,
        'referenceNumber' => $blank,
    ]));

    expect($fingerprint)->toBe(requestFingerprintOf(requestFingerprintHead('2')));
})->with([
    'null' => [null],
    'empty' => [''],
    'spaces' => ['   '],
]);

it('signs the references of a service payment built through the facade', function (): void {
    $request = Sisp::buildRequestPayload(PaymentRequestData::from([
        'amount' => '250.75',
        'merchantRef' => 'R20261217090000',
        'merchantSession' => 'S20261217090000',
        'timeStamp' => '2026-12-17 09:00:00',
        'currency' => '132',
        'transactionCode' => '2',
        'entityCode' => '01001',
        'referenceNumber' => '000000123',
    ]));

    expect($request->entityCode)->toBe('01001')
        ->and($request->referenceNumber)->toBe('000000123')
        ->and($request->fingerprint)->toBe(requestFingerprintOf(requestFingerprintHead('2').'1001'.'123'));
});

it('signs a reference number sent without an entity code, and the reverse', function (array $fields, string $signed): void {
    $fingerprint = $this->action->handle(requestFingerprintData(['transactionCode' => '3', ...$fields]));

    expect($fingerprint)->toBe(requestFingerprintOf(requestFingerprintHead('3').$signed));
})->with([
    'reference number only' => [['entityCode' => '', 'referenceNumber' => '0009912345'], '9912345'],
    'entity code only' => [['entityCode' => '00003', 'referenceNumber' => ' '], '3'],
]);

it('trims only the characters Java trims before parsing', function (): void {
    $fingerprint = $this->action->handle(requestFingerprintData([
        'transactionCode' => '2',
        'entityCode' => "\u{00A0}00101",
        'referenceNumber' => "\t000012345\n",
    ]));

    expect($fingerprint)->toBe(requestFingerprintOf(requestFingerprintHead('2')."\u{00A0}00101".'12345'));
});

it('appends the trimmed token of a token purchase right after the transaction code', function (): void {
    $fingerprint = $this->action->handle(requestFingerprintData([
        'transactionCode' => '6',
        'token' => ' 123456789 ',
    ]));

    expect($fingerprint)->toBe(requestFingerprintOf(requestFingerprintHead('6').'123456789'));
});

it('appends the token after the entity code and the reference number of a service payment', function (): void {
    $fingerprint = $this->action->handle(requestFingerprintData([
        'transactionCode' => '2',
        'entityCode' => '10001',
        'referenceNumber' => '001000000',
        'token' => '123456789',
    ]));

    expect($fingerprint)->toBe(requestFingerprintOf(requestFingerprintHead('2').'10001'.'1000000'.'123456789'));
});

it('leaves a blank token out of the fingerprint', function (?string $token): void {
    $fingerprint = $this->action->handle(requestFingerprintData(['token' => $token]));

    expect($fingerprint)->toBe(requestFingerprintOf(requestFingerprintHead('1')));
})->with([
    'null' => [null],
    'empty' => [''],
    'spaces' => ['   '],
]);

it('signs the token whatever the transaction code', function (string $transactionCode): void {
    $fingerprint = $this->action->handle(requestFingerprintData([
        'transactionCode' => $transactionCode,
        'token' => '123456789',
    ]));

    expect($fingerprint)->toBe(requestFingerprintOf(requestFingerprintHead($transactionCode).'123456789'));
})->with(['purchase' => '1', 'recharge' => '3', 'token cancellation' => '7']);

it('trims a long run of spaces around a reference in linear time', function (): void {
    $padding = str_repeat(' ', 200_000);

    $fingerprint = $this->action->handle(requestFingerprintData([
        'transactionCode' => '2',
        'entityCode' => $padding.'00101'.$padding,
    ]));

    expect($fingerprint)->toBe(requestFingerprintOf(requestFingerprintHead('2').'101'));
});
