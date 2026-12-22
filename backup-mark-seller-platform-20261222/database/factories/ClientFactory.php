<?php

namespace Database\Factories;

use App\Domain\Clients\ClientStatus;
use App\Domain\Clients\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Client> */
class ClientFactory extends Factory
{
    protected $model = Client::class;

    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'sector' => fake()->randomElement(['Construção', 'Retalho', 'Saúde', 'Educação']),
            'location' => 'Luanda, Angola',
            'status' => ClientStatus::Activo,
        ];
    }
}
