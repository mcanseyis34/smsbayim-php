<?php

declare(strict_types=1);

namespace SMSBayim\Http;

final class Response
{
    /** @var int */
    public $status;
    /** @var array<string, string> Başlık adları küçük harfle. */
    public $headers;
    /** @var string */
    public $body;

    /** @param array<string, string> $headers */
    public function __construct(int $status, array $headers, string $body)
    {
        $this->status = $status;
        $this->headers = array_change_key_case($headers, CASE_LOWER);
        $this->body = $body;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
