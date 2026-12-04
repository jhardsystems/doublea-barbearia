<?php
declare(strict_types=1);

namespace DoubleA;

/** Erros de validação apresentáveis ao utilizador (mensagens já em português). */
final class ValidationException extends \RuntimeException
{
    /**
     * @param array<string,string> $errors campo => mensagem
     * @param string $kind 'validation' ou 'rate_limited'
     */
    public function __construct(
        public readonly array $errors,
        string $message = 'Revê os campos assinalados.',
        public readonly string $kind = 'validation',
    ) {
        parent::__construct($message);
    }
}
