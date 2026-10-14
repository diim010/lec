<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Address;

use InvalidArgumentException;
use JsonSerializable;

/**
 * Postal address value object, also used as an immutable snapshot on documents
 * (orders, invoices, tax calculations). Country is ISO 3166-1 alpha-2.
 */
final readonly class Address implements JsonSerializable
{
    public function __construct(
        public string $countryCode,
        public ?string $city = null,
        public ?string $postcode = null,
        public ?string $regionCode = null,
        public ?string $line1 = null,
        public ?string $line2 = null,
        public ?string $company = null,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $phone = null,
    ) {
        if (! preg_match('/^[A-Z]{2}$/', $countryCode)) {
            throw new InvalidArgumentException("Invalid ISO country code [{$countryCode}].");
        }
    }

    /**
     * @param  array<string, mixed>  $data  snake_case keys (country_code, region_code, line1...)
     */
    public static function fromArray(array $data): self
    {
        $s = fn (string $key): ?string => isset($data[$key]) && $data[$key] !== '' ? (string) $data[$key] : null;

        return new self(
            countryCode: strtoupper((string) ($data['country_code'] ?? '')),
            city: $s('city'),
            postcode: $s('postcode'),
            regionCode: $s('region_code'),
            line1: $s('line1'),
            line2: $s('line2'),
            company: $s('company'),
            firstName: $s('first_name'),
            lastName: $s('last_name'),
            phone: $s('phone'),
        );
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'country_code' => $this->countryCode,
            'region_code' => $this->regionCode,
            'postcode' => $this->postcode,
            'city' => $this->city,
            'line1' => $this->line1,
            'line2' => $this->line2,
            'company' => $this->company,
            'first_name' => $this->firstName,
            'last_name' => $this->lastName,
            'phone' => $this->phone,
        ];
    }

    /**
     * @return array<string, string|null>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function oneLine(): string
    {
        return implode(', ', array_filter([$this->line1, $this->line2, $this->postcode, $this->city, $this->regionCode, $this->countryCode]));
    }
}
