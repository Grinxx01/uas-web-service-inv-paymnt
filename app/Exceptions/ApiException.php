<?php

namespace App\Exceptions;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ApiException extends RuntimeException implements Responsable
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 409,
        public readonly array $context = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function conflict(string $errorCode, string $message, array $context = []): self
    {
        return new self($errorCode, $message, 409, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function unprocessable(string $errorCode, string $message, array $context = []): self
    {
        return new self($errorCode, $message, 422, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function unauthorized(string $errorCode, string $message, array $context = []): self
    {
        return new self($errorCode, $message, 401, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function forbidden(string $errorCode, string $message, array $context = []): self
    {
        return new self($errorCode, $message, 403, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function badRequest(string $errorCode, string $message, array $context = []): self
    {
        return new self($errorCode, $message, 400, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function paymentRequired(string $errorCode, string $message, array $context = []): self
    {
        return new self($errorCode, $message, 402, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function upstream(string $errorCode, string $message, array $context = []): self
    {
        return new self($errorCode, $message, 502, $context);
    }

    public function toResponse($request): JsonResponse
    {
        $body = [
            'message' => $this->getMessage(),
            'error' => Str::upper($this->errorCode),
        ];

        if ($this->context !== []) {
            $body = array_merge($body, $this->context);
        }

        if ($request instanceof Request) {
            $body['path'] = $request->path();
            $body['timestamp'] = now()->toIso8601String();
        }

        return response()->json($body, $this->status);
    }
}
