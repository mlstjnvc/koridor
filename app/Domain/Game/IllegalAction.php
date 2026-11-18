<?php

declare(strict_types=1);

namespace App\Domain\Game;

use DomainException;

final class IllegalAction extends DomainException
{
    public function __construct(public readonly ActionError $error)
    {
        parent::__construct($error->value);
    }
}
