<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * One record an import from another system brought in (see the create_import_records_table migration): which row of the
 * other system became which row here.
 */
class ImportRecord extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'source', 'entity', 'source_id', 'record_type', 'record_id'];
}
