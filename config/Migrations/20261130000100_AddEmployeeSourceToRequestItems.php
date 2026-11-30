<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddEmployeeSourceToRequestItems extends BaseMigration
{
    public function change(): void
    {
        $this->table('request_items')
            ->addColumn('employee_source', 'string', ['limit' => 6, 'null' => true])
            ->update();
    }
}
