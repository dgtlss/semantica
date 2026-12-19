<?php

namespace Dgtlss\Semantica\Tests;

use Dgtlss\Semantica\Traits\HasEmbeddings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Post extends Model
{
    use HasEmbeddings,SoftDeletes;

    protected $table = 'test_models';

    protected $guarded = [];
}
