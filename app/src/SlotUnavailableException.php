<?php
declare(strict_types=1);

namespace DoubleA;

/** O horário pedido já não está disponível (ocupado entretanto, fora do horário, etc.). */
final class SlotUnavailableException extends \RuntimeException
{
}
