<?php

namespace Database\Factories;

use App\Enums\IssueCategory;
use App\Enums\IssueProduct;
use App\Enums\IssueStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class TicketFactory extends Factory
{
    protected $model = Ticket::class;

    /**
     * code 不在這裡給：TicketObserver 的 creating 會蓋掉，兩邊都寫只會
     * 讓人以為 factory 說了算。
     *
     * assign_user_id 預設留空 —— 每一張單都順手 new 一個 User 的話，
     * 測試裡的使用者數量會莫名其妙變兩倍。要指派就用 assignedTo()。
     */
    public function definition(): array
    {
        return [
            'title' => $this->faker->sentence(4),
            'description' => $this->faker->text(120),
            'product' => $this->faker->randomElement(IssueProduct::cases())->value,
            'category' => $this->faker->randomElement(IssueCategory::cases())->value,
            'status' => IssueStatus::Open->value,
            'enable' => true,
            'user_id' => User::factory(),
            'assign_user_id' => null,
        ];
    }

    public function assignedTo(User $user): static
    {
        return $this->state(fn () => ['assign_user_id' => $user->id]);
    }

    public function status(IssueStatus $status): static
    {
        return $this->state(fn () => ['status' => $status->value]);
    }
}
