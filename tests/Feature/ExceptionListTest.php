<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExceptionListTest extends TestCase
{
    use RefreshDatabase;

    public function test_exception_list_works_for_admin_and_customer(): void
    {
        $this->seed();
        Sanctum::actingAs(User::where('role', 'admin')->first());
        $this->getJson('/api/exceptions')->assertOk()->assertJsonStructure(['data']);
        Sanctum::actingAs(User::where('email', 'andi@customer.test')->first());
        $this->getJson('/api/exceptions')->assertOk();
    }
}