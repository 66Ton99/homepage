<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Nothing is ever hard-deleted through the application. Removal is a status
 * that hides the vehicle from readers — its public URL answers 410 — while the
 * record and its whole history stay readable to moderators.
 */
enum VehicleStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Removed = 'removed';
}
