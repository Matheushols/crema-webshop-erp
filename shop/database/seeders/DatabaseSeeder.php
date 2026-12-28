<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Auth\Role;
use App\Auth\User;
use Crema\ControlDesk\Prompts\PromptLibrary;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Runs on every start, so it only adds what is missing. */
final class DatabaseSeeder extends Seeder
{
    public function run(PromptLibrary $prompts): void
    {
        DB::table('products')->insertOrIgnore([
            [
                'sku' => 'ESP-HOUSE-250', 'name' => 'House Espresso 250 g', 'price' => '9.50',
                'facts' => 'Blend for espresso. Medium-dark roast. Tastes of dark chocolate and hazelnut. 250 g bag, whole beans.',
                'stored_text' => 'Our everyday espresso blend. Medium-dark, with dark chocolate and hazelnut. 250 g of whole beans.',
            ],
            [
                'sku' => 'FIL-ETHIO-1000', 'name' => 'Ethiopia Filter 1 kg', 'price' => '24.00',
                'facts' => 'Coffee from Ethiopia for filter. Light roast. Tastes of bergamot and apricot. 1 kg bag, whole beans.',
                'stored_text' => 'A light roast from Ethiopia for filter coffee, with bergamot and apricot. 1 kg of whole beans.',
            ],
        ]);

        // The fictional shop has already taken 411 orders.
        DB::table('order_numbers')->insertOrIgnore(['id' => 1, 'last_number' => 411]);

        $this->controlDeskUsers();
        $prompts->import();
    }

    /** One fictional person per role. Without CONTROL_DESK_PASSWORD nobody can sign in. */
    private function controlDeskUsers(): void
    {
        $password = config()->string('crema.shop.control_desk_password');

        if ($password === '') {
            $this->command?->warn('CONTROL_DESK_PASSWORD is not set: no Control Desk users were created.');

            return;
        }

        foreach ([
            ['Cato', 'catalogue@crema.test', Role::Catalogue],
            ['Olli', 'operations@crema.test', Role::Operations],
            ['Alex', 'author@crema.test', Role::PromptAuthor],
            ['Robin', 'approver@crema.test', Role::PromptApprover],
        ] as [$name, $email, $role]) {
            User::query()->updateOrCreate(['email' => $email], ['name' => $name, 'password' => $password, 'role' => $role]);
        }
    }
}
