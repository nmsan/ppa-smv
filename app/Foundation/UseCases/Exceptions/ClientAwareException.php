<?php

declare(strict_types=1);

namespace App\Foundation\UseCases\Exceptions;

use RuntimeException;

/**
 * A business-rule refusal whose message is safe to show the person. Rendered once,
 * in bootstrap/app.php: 403 and 404 as error pages, anything else as a form error
 * on the page they came from (the `form` field unless a field is named).
 *
 * Modules extend it with named constructors (e.g. MembershipException::notYourBatch()).
 */
class ClientAwareException extends RuntimeException
{
    /** @param  array<string, string>  $errors  field => message, as in a validation error */
    final public function __construct(
        string $message,
        private readonly int $status = 422,
        private readonly array $errors = [],
    ) {
        parent::__construct($message);
    }

    /** Points the message at one form field, the way a validation error would. */
    protected static function onField(string $field, string $message): static
    {
        return new static($message, 422, [$field => $message]);
    }

    protected static function forbidden(string $message): static
    {
        return new static($message, 403);
    }

    protected static function notFound(string $message): static
    {
        return new static($message, 404);
    }

    public function status(): int
    {
        return $this->status;
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors === [] ? ['form' => $this->getMessage()] : $this->errors;
    }
}
