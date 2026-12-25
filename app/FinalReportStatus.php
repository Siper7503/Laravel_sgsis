<?php

namespace App;

enum FinalReportStatus: string
{
    case Draft = 'draft';
    case SubmittedToDgss = 'submitted_to_dgss';
    case ReturnedToDse = 'returned_to_dse';
    case Approved = 'approved';

    public function canBeEditedByDse(): bool
    {
        return in_array($this, [self::Draft, self::ReturnedToDse], true);
    }

    public function canBeReviewedByDgss(): bool
    {
        return $this === self::SubmittedToDgss;
    }

    /**
     * @return array<int, self>
     */
    public static function visibleToDgss(): array
    {
        return [
            self::SubmittedToDgss,
            self::ReturnedToDse,
            self::Approved,
        ];
    }
}
