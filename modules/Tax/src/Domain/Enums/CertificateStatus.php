<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\Enums;

enum CertificateStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Expired = 'expired';
}
