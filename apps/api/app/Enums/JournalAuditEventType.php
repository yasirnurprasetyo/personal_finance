<?php

namespace App\Enums;

enum JournalAuditEventType: string
{
    case JOURNAL_CREATED = 'JOURNAL_CREATED';
    case JOURNAL_UPDATED = 'JOURNAL_UPDATED';
    case JOURNAL_DELETED = 'JOURNAL_DELETED';
    case JOURNAL_POSTED = 'JOURNAL_POSTED';
    case JOURNAL_REVERSED = 'JOURNAL_REVERSED';
}
