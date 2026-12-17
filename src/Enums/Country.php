<?php

namespace Tmoh\OrangeMoney\Enums;

/**
 * Countries served by the Orange Money Business API.
 */
enum Country: string
{
    case Sandbox = 'sx';
    case Botswana = 'bw';
    case Cameroon = 'cm';
    case CentralAfricanRepublic = 'cf';
    case DrCongo = 'cd';
    case Guinea = 'gn';
    case GuineaBissau = 'gw';
    case IvoryCoast = 'ci';
    case Liberia = 'lr';
    case Madagascar = 'mg';
    case Mali = 'ml';
    case Morocco = 'ma';
    case Senegal = 'sn';
    case SierraLeone = 'sl';

    /**
     * Default ISO 4217 currency. DR Congo and Liberia also accept USD:
     * pass it explicitly or set it in the config.
     */
    public function currency(): string
    {
        return match ($this) {
            self::Sandbox => 'OUV',
            self::Botswana => 'BWP',
            self::DrCongo => 'CDF',
            self::Cameroon, self::CentralAfricanRepublic => 'XAF',
            self::Guinea => 'GNF',
            self::GuineaBissau, self::IvoryCoast, self::Mali, self::Senegal => 'XOF',
            self::Liberia => 'LRD',
            self::Madagascar => 'MGA',
            self::Morocco => 'MAD',
            self::SierraLeone => 'SLE',
        };
    }
}
