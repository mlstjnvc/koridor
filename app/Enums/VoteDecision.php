<?php

namespace App\Enums;

enum VoteDecision: string
{
    case Approve = 'approve';
    case Decline = 'decline';
}
