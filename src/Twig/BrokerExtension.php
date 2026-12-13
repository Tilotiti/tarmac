<?php

namespace App\Twig;

use App\Security\Broker\PassCodec;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class BrokerExtension extends AbstractExtension
{
    public function __construct(private readonly PassCodec $codec)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('broker_enabled', $this->codec->canVerify(...))];
    }
}
