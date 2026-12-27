<?php

namespace App\Enums;

/** What a provider can do. The interface adapts to it. */
enum ProviderCapability: string
{
    case DeliveryEvents = 'delivery_events';
    case BounceEvents = 'bounce_events';
    case ComplaintEvents = 'complaint_events';
    case DomainManagement = 'domain_management';
}
