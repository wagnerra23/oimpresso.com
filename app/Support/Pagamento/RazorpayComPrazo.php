<?php

declare(strict_types=1);

namespace App\Support\Pagamento;

use WpOrg\Requests\Capability;
use WpOrg\Requests\Requests;
use WpOrg\Requests\Transport;
use WpOrg\Requests\Transport\Curl;

/**
 * A biblioteca da Razorpay espera até 60 s por chamada, sem opção para mudar, e o pagamento pelo link faz duas. Este
 * transporte é o mesmo dela, com a espera limitada: a venda fica travada enquanto a operadora responde (UC-SH-23).
 */
final class RazorpayComPrazo implements Transport
{
    public const SEGUNDOS = 20;

    /** Vale para as chamadas seguintes deste pedido. Só a Razorpay usa esta biblioteca de conexão. */
    public static function ligar(): void
    {
        foreach ([true, false] as $ssl) {
            Requests::$transport[serialize([Capability::SSL => $ssl])] = self::class;
        }
    }

    public function request($url, $headers = [], $data = [], $options = [])
    {
        return (new Curl())->request($url, $headers, $data, self::comPrazo($options));
    }

    public function request_multiple($requests, $options)
    {
        return (new Curl())->request_multiple($requests, self::comPrazo($options));
    }

    public static function test($capabilities = [])
    {
        return Curl::test($capabilities);
    }

    /** @param array<string, mixed> $options @return array<string, mixed> */
    private static function comPrazo(array $options): array
    {
        return ['timeout' => min(self::SEGUNDOS, $options['timeout'] ?? self::SEGUNDOS)] + $options;
    }
}
