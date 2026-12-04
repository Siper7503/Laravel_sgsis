<?php

namespace App;

enum TwoFactorRecoveryStatus: string
{
    case PendingReview = 'pending_review';
    case AwaitingConfirmation = 'awaiting_confirmation';
    case Completed = 'completed';
    case Rejected = 'rejected';
}
