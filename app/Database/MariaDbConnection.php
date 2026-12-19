<?php

namespace App\Database;

/** Laravel's MariaDb connection, writing every bound time in the app's timezone (WritesTimesInTheAppTimezone). */
class MariaDbConnection extends \Illuminate\Database\MariaDbConnection
{
    use WritesTimesInTheAppTimezone;
}
