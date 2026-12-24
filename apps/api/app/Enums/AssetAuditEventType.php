<?php

namespace App\Enums;

enum AssetAuditEventType: string
{
    case ASSET_CREATED = 'ASSET_CREATED';
    case ASSET_UPDATED = 'ASSET_UPDATED';
    case ASSET_ACQUIRED = 'ASSET_ACQUIRED';
    case ASSET_VALUE_ADJUSTED = 'ASSET_VALUE_ADJUSTED';
    case ASSET_DISPOSED = 'ASSET_DISPOSED';
}
