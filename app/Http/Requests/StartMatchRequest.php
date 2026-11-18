<?php

namespace App\Http\Requests;

use App\Enums\MatchMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartMatchRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::enum(MatchMode::class)],
            'player_count' => ['required', 'integer', 'between:2,4'],
        ];
    }

    public function mode(): MatchMode
    {
        return MatchMode::from($this->string('mode')->value());
    }

    public function playerCount(): int
    {
        return $this->integer('player_count');
    }
}
