<?php

namespace App\Services;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

class TransporteGmail extends AbstractTransport
{
    public function __construct(
        private ServicioGmail $gmail,
        ?EventDispatcherInterface $dispatcher = null,
        ?LoggerInterface $logger = null,
    ) {
        parent::__construct($dispatcher, $logger);
    }

    protected function doSend(SentMessage $message): void
    {
        $this->gmail->enviarMensajeOriginal($message->toString());
    }

    public function __toString(): string
    {
        return 'gmail+api://gmail.googleapis.com';
    }
}
