<?php
declare(strict_types=1);

namespace Uploderbot\Shared\Enums;

/**
 * سطح مخاطب مجاز هر مسیر روتر
 */
enum Audience: string
{
    case Any   = 'any';
    case Admin = 'admin';
    case User  = 'user';
}
