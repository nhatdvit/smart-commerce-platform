<?php

declare(strict_types=1);

namespace App\Modules\Reporting;

use Illuminate\Support\ServiceProvider;

/**
 * Reporting module wiring.
 *
 * Deliberately almost empty, and that is the design: this module owns no
 * tables, no repositories and no policies. It composes figures out of the read
 * models Order, Finance and Catalog export, each of which binds its own
 * implementation in its own provider (CLAUDE.md sections 3 and 4). The use
 * case is a plain class the container can build from those interfaces, so
 * there is nothing left to register here.
 *
 * It is listed in bootstrap/providers.php all the same, so that the set of
 * active modules stays one readable list and this one does not look absent.
 */
final class ReportingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }
}
