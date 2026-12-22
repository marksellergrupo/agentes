<?php

/*
 * Pagamentos dos pacotes. Por agora o pagamento é por transferência, depósito ou Multicaixa Express,
 * com comprovativo; a equipa Mark Seller confirma no /admin (Pagamentos).
 * Os dados abaixo aparecem à empresa na página Assinatura.
 */
return [
    'bank' => env('BILLING_BANK', ''),
    'account_holder' => env('BILLING_ACCOUNT_HOLDER', 'Mark Seller'),
    'iban' => env('BILLING_IBAN', ''),
    'multicaixa_express' => env('BILLING_MULTICAIXA_EXPRESS', ''),
    'contact' => env('BILLING_CONTACT', ''), // email ou WhatsApp para dúvidas de pagamento

    // Comprovativos: disco privado (storage/app/private), nunca acessível pelo site.
    'proof_disk' => 'local',
    'proof_directory' => 'comprovativos',
];
