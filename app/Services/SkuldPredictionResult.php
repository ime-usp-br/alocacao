<?php

namespace App\Services;

/**
 * Resultado tipado da consulta ao microsserviço Skuld.
 *
 * Distingue resposta com predições (`ok`), resposta HTTP 200 sem predições
 * (`vazio`) e falha de HTTP/rede/validação (`falha`).
 */
class SkuldPredictionResult
{
    public const STATE_OK = 'ok';
    public const STATE_EMPTY = 'vazio';
    public const STATE_FAILURE = 'falha';

    public string $state;

    /** @var array<string, int> Mapa "coddis|codtur" => capacidade_sugerida. */
    public array $predictions;

    /** @var array<string, int> Mapa "coddis|codtur" => estmtr (baseline/diagnóstico). */
    public array $baseline;

    public ?int $status;

    public ?string $reason;

    public function __construct(
        string $state,
        array $predictions = [],
        ?int $status = null,
        ?string $reason = null,
        array $baseline = []
    ) {
        $this->state = $state;
        $this->predictions = $predictions;
        $this->status = $status;
        $this->reason = $reason;
        $this->baseline = $baseline;
    }

    public static function ok(array $predictions, int $status = 200, array $baseline = []): self
    {
        return new self(self::STATE_OK, $predictions, $status, null, $baseline);
    }

    public static function empty(int $status = 200, array $baseline = []): self
    {
        return new self(self::STATE_EMPTY, [], $status, null, $baseline);
    }

    public static function failure(?string $reason, ?int $status = null): self
    {
        return new self(self::STATE_FAILURE, [], $status, $reason);
    }

    public function state(): string
    {
        return $this->state;
    }

    public function predictions(): array
    {
        return $this->predictions;
    }

    public function baseline(): array
    {
        return $this->baseline;
    }

    public function status(): ?int
    {
        return $this->status;
    }

    public function reason(): ?string
    {
        return $this->reason;
    }

    public function isOk(): bool
    {
        return $this->state === self::STATE_OK;
    }

    public function isEmpty(): bool
    {
        return $this->state === self::STATE_EMPTY;
    }

    public function isFailure(): bool
    {
        return $this->state === self::STATE_FAILURE;
    }
}
