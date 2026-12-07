<?php

namespace App\Enums;

/**
 * SUNAT Catálogo No. 20: Motivos de traslado.
 */
enum DespatchReason: string
{
    case Sale = '01';
    case Purchase = '02';
    case TransferBetweenEstablishments = '04';
    case Import = '08';
    case Export = '09';
    case Other = '13';
    case SalePendingConfirmation = '14';
    case ItinerantIssuer = '18';
    case NoCustomsDestination = '19';
}
