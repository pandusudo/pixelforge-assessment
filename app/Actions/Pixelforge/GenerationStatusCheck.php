<?php

namespace App\Actions\Pixelforge;

enum GenerationStatusCheck
{
    case Checked;
    case Deferred;
    case CoolingDown;
    case Ineligible;
}
