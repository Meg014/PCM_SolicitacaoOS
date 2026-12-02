<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddServiceDetailToServiceRequests extends BaseMigration
{
    public function change(): void
    {
        $this->table('service_requests')
            ->addColumn('service_detail', 'string', ['limit' => 40, 'null' => true])
            ->update();
    }
}
