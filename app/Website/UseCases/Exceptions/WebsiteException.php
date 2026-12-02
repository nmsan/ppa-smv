<?php

declare(strict_types=1);

namespace App\Website\UseCases\Exceptions;

use App\Foundation\UseCases\Exceptions\ClientAwareException;

final class WebsiteException extends ClientAwareException
{
    public static function onlyEditors(): self
    {
        return self::forbidden('Only content editors can change the website.');
    }

    public static function unknownContentType(): self
    {
        return self::notFound('There is no such website content.');
    }

    public static function entryNotFound(): self
    {
        return self::notFound('That item is not on the website.');
    }

    public static function pageNotFound(): self
    {
        return self::notFound('Page not found.');
    }
}
