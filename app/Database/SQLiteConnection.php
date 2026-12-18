<?php

namespace App\Database;

/** Laravel's SQLite connection, writing every bound time in the app's timezone (WritesTimesInTheAppTimezone). */
class SQLiteConnection extends \Illuminate\Database\SQLiteConnection
{
    use WritesTimesInTheAppTimezone;
}
