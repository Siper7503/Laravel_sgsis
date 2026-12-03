<?php

namespace App;

enum AccountRecoveryStatus: string
{
    case PendingReview = 'pending_review';
    case AwaitingContactVerification = 'awaiting_contact_verification';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
}
