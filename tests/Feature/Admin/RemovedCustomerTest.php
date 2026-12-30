<?php

namespace Tests\Feature\Admin;

use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RemovedCustomerTest extends TestCase
{
    use RefreshDatabase;

    /** The database refuses to delete such a customer, but it can be told not to look. */
    public function test_what_a_removed_customer_left_can_still_be_opened(): void
    {
        config(['billing.require_staff_2fa' => false]);
        $this->seed(DemoSeeder::class);
        DB::statement('PRAGMA defer_foreign_keys = ON');
        foreach (['invoices', 'services', 'domains'] as $table) {
            DB::table($table)->update(['user_id' => 999]);
        }
        $this->actingAs(User::query()->where('email', DemoSeeder::ADMIN)->firstOrFail());

        $this->get(route('dashboard'))->assertOk()->assertInertia(fn ($page) => $page->where('latest.invoices.0.customer', 'Removed customer'));
        foreach (['invoices' => Invoice::class, 'services' => Service::class, 'domains' => Domain::class] as $name => $model) {
            $this->get(route("admin.{$name}.index"))->assertOk()
                ->assertInertia(fn ($page) => $page->where("{$name}.data.0.customer", ['name' => 'Removed customer', 'email' => '']));
            $this->get(route("admin.{$name}.show", $model::query()->firstOrFail()))->assertOk();
        }
        $this->get(route('admin.invoices.pdf', Invoice::query()->firstOrFail()))->assertOk();
        $this->getJson(route('admin.search', ['q' => 'demo']))->assertOk();
    }
}
