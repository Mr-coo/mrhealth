<?php

namespace App\Enums;

enum IntegrationService: string
{
    case BpjsVclaim = 'bpjs_vclaim';
    case BpjsAntrean = 'bpjs_antrean';
    case SatuSehat = 'satusehat';
}
