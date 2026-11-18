<?php

namespace App\Http\Requests;

use App\Domain\Game\Action;
use App\Domain\Game\MovePawn;
use App\Domain\Game\PlaceWall;
use App\Domain\Game\Position;
use App\Domain\Game\Wall;
use Illuminate\Foundation\Http\FormRequest;

class SubmitMoveRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'in:pawn,wall'],
            'to' => ['required_if:type,pawn', 'string', 'regex:/^[a-i][1-9]$/'],
            'wall' => ['required_if:type,wall', 'string', 'regex:/^[a-i][1-9][hv]$/'],
            'version' => ['required', 'integer', 'min:0'],
        ];
    }

    public function action(): Action
    {
        return $this->validated('type') === 'pawn'
            ? new MovePawn(Position::fromNotation($this->string('to')->value()))
            : new PlaceWall(Wall::fromNotation($this->string('wall')->value()));
    }

    public function expectedVersion(): int
    {
        return $this->integer('version');
    }
}
