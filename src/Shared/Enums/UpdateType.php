<?php
declare(strict_types=1);

namespace Uploderbot\Shared\Enums;

/**
 * نوع آپدیت دریافتی از Telegram Bot API
 */
enum UpdateType: string
{
    case Message       = 'message';
    case EditedMessage = 'edited_message';
    case CallbackQuery = 'callback_query';
    case InlineQuery   = 'inline_query';
    case ChatMember    = 'chat_member';
    case MyChatMember  = 'my_chat_member';
    case Other         = 'other';
}
