<?php

namespace Rushing\NotificationStatus\Tests\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;

class TestNotifiable extends Model
{
    use Notifiable;

    protected $table = 'test_notifiables';

    protected $guarded = [];

    public $timestamps = false;

    public static function bootMigration(): void
    {
        $schema = app('db')->connection()->getSchemaBuilder();

        if (! $schema->hasTable('test_notifiables')) {
            $schema->create('test_notifiables', function ($table) {
                $table->increments('id');
                $table->string('email')->nullable();
            });
        }
    }
}
