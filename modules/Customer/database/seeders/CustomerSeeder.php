<?php

declare(strict_types=1);

namespace Modules\Customer\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Customer\Domain\Enums\CustomerType;
use Modules\Customer\Domain\Models\Address;
use Modules\Customer\Domain\Models\Customer;
use Modules\Customer\Domain\Models\CustomerGroup;

/**
 * Idempotent. Customer groups are reference data and always seeded; demo customers
 * (persons and businesses, RU and EU) only in local and testing environments.
 */
final class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        $groups = $this->seedGroups();

        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        activity()->withoutLogging(function () use ($groups): void {
            foreach ($this->demoCustomers() as $row) {
                [$type, $group, $first, $last, $email, $phone, $taxId, $marketing, $country, $city, $postcode, $line1, $company] = $row;

                if (Customer::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
                    continue;
                }

                $customer = Customer::query()->create([
                    'group_id' => $groups[$group]->id,
                    'type' => $type,
                    'email' => $email,
                    'first_name' => $first,
                    'last_name' => $last,
                    'phone' => $phone,
                    'locale' => $country === 'RU' ? 'ru' : 'en',
                    'currency' => $country === 'RU' ? 'RUB' : 'EUR',
                    'tax_id' => $taxId,
                    'accepts_marketing' => $marketing,
                ]);
                $customer->syncMarketingConsent();
                $customer->save();

                $customer->addresses()->save(new Address([
                    'label' => $type === CustomerType::Business ? 'Office' : 'Home',
                    'first_name' => $first,
                    'last_name' => $last,
                    'company' => $company,
                    'line1' => $line1,
                    'city' => $city,
                    'postcode' => $postcode,
                    'country_code' => $country,
                    'phone' => $phone,
                    'tax_id' => $taxId,
                    'is_default_billing' => true,
                    'is_default_shipping' => true,
                ]));
            }
        });
    }

    /**
     * @return array<string, CustomerGroup>
     */
    private function seedGroups(): array
    {
        $groups = [];

        foreach ([
            ['retail', ['ru' => 'Розница', 'en' => 'Retail'], false, true],
            ['wholesale', ['ru' => 'Опт', 'en' => 'Wholesale'], true, false],
            ['vip', ['ru' => 'VIP', 'en' => 'VIP'], false, false],
        ] as [$code, $name, $isB2b, $isDefault]) {
            $group = CustomerGroup::query()->firstOrNew(['code' => $code]);

            if (! $group->exists) {
                $group->fill(['name' => $name, 'is_b2b' => $isB2b, 'is_default' => $isDefault])->save();
            }

            $groups[$code] = $group;
        }

        return $groups;
    }

    /**
     * @return list<array{CustomerType, string, string, string, string, string, string|null, bool, string, string, string, string, string|null}>
     */
    private function demoCustomers(): array
    {
        $p = CustomerType::Person;
        $b = CustomerType::Business;

        return [
            [$p, 'retail', 'Анна', 'Смирнова', 'anna.smirnova@example.test', '+79161234501', null, true, 'RU', 'Москва', '101000', 'ул. Тверская, 12, кв. 5', null],
            [$p, 'retail', 'Дмитрий', 'Кузнецов', 'dmitry.kuznetsov@example.test', '+79161234502', null, false, 'RU', 'Санкт-Петербург', '190000', 'Невский пр., 28', null],
            [$p, 'vip', 'Елена', 'Попова', 'elena.popova@example.test', '+79161234503', null, true, 'RU', 'Казань', '420111', 'ул. Баумана, 7', null],
            [$p, 'retail', 'Игорь', 'Волков', 'igor.volkov@example.test', '+79161234504', null, false, 'RU', 'Новосибирск', '630099', 'Красный пр., 50', null],
            [$p, 'retail', 'Мария', 'Соколова', 'maria.sokolova@example.test', '+79161234505', null, true, 'RU', 'Екатеринбург', '620014', 'ул. Вайнера, 9', null],
            [$b, 'wholesale', 'Сергей', 'Морозов', 'sergey.morozov@stroytech.example.test', '+74951234506', '7701234567', false, 'RU', 'Москва', '125009', 'Газетный пер., 3, офис 21', 'ООО «СтройТех»'],
            [$b, 'wholesale', 'Ольга', 'Новикова', 'olga.novikova@sibopt.example.test', '+73831234507', '5401234567', true, 'RU', 'Новосибирск', '630004', 'ул. Ленина, 100', 'ООО «СибОпт»'],
            [$b, 'wholesale', 'Павел', 'Фёдоров', 'pavel.fedorov@nordtrade.example.test', '+78121234508', '7801234567', false, 'RU', 'Санкт-Петербург', '191025', 'ул. Рубинштейна, 15', 'АО «НордТрейд»'],
            [$p, 'retail', 'Hans', 'Müller', 'hans.mueller@example.test', '+4915112345601', null, true, 'DE', 'Berlin', '10115', 'Invalidenstraße 43', null],
            [$p, 'vip', 'Claire', 'Dubois', 'claire.dubois@example.test', '+33612345602', null, true, 'FR', 'Paris', '75008', '14 Rue de Rivoli', null],
            [$p, 'retail', 'Marco', 'Rossi', 'marco.rossi@example.test', '+393331234603', null, false, 'IT', 'Milano', '20121', 'Via Montenapoleone 8', null],
            [$p, 'retail', 'Sofia', 'García', 'sofia.garcia@example.test', '+34612345604', null, true, 'ES', 'Madrid', '28013', 'Calle Mayor 21', null],
            [$p, 'retail', 'Jan', 'de Vries', 'jan.devries@example.test', '+31612345605', null, false, 'NL', 'Amsterdam', '1012', 'Damrak 70', null],
            [$p, 'retail', 'Katarzyna', 'Nowak', 'katarzyna.nowak@example.test', '+48512345606', null, true, 'PL', 'Warszawa', '00-001', 'ul. Marszałkowska 10', null],
            [$b, 'wholesale', 'Thomas', 'Schneider', 'thomas.schneider@bauwerk.example.test', '+4930123456', 'DE123456789', false, 'DE', 'Hamburg', '20095', 'Mönckebergstraße 7', 'Bauwerk GmbH'],
            [$b, 'wholesale', 'Élodie', 'Martin', 'elodie.martin@maisonpro.example.test', '+33140123456', 'FR12345678901', true, 'FR', 'Lyon', '69002', '25 Rue de la République', 'Maison Pro SAS'],
            [$b, 'wholesale', 'Giulia', 'Bianchi', 'giulia.bianchi@edilnord.example.test', '+390212345678', 'IT01234567890', false, 'IT', 'Torino', '10121', 'Via Roma 33', 'Edilnord S.r.l.'],
            [$b, 'vip', 'Pieter', 'Jansen', 'pieter.jansen@dutchsupply.example.test', '+31201234567', 'NL123456789B01', true, 'NL', 'Rotterdam', '3011', 'Coolsingel 40', 'Dutch Supply B.V.'],
            [$b, 'wholesale', 'Piotr', 'Kowalski', 'piotr.kowalski@budmax.example.test', '+48221234567', 'PL1234567890', false, 'PL', 'Kraków', '30-001', 'ul. Floriańska 5', 'Budmax Sp. z o.o.'],
            [$p, 'vip', 'Lucía', 'Fernández', 'lucia.fernandez@example.test', '+34911234567', null, true, 'ES', 'Barcelona', '08002', 'Passeig de Gràcia 55', null],
        ];
    }
}
