<?php

namespace App\Database;

/** Laravel's MySql connection, writing every bound time in the app's timezone (WritesTimesInTheAppTimezone). */
class MySqlConnection extends \Illuminate\Database\MySqlConnection
{
    use WritesTimesInTheAppTimezone;
}
