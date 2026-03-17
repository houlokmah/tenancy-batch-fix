<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Batch Table
    |--------------------------------------------------------------------------
    |
    | The database table used to store job batch information. When null, falls
    | through to config('queue.batching.table'), which defaults to 'job_batches'.
    |
    */

    'table' => null,

    /*
    |--------------------------------------------------------------------------
    | Batch Database Connection
    |--------------------------------------------------------------------------
    |
    | The database connection used for job batches. When null, falls through to
    | config('queue.batching.database'), which typically resolves to the current
    | default connection. In a multi-tenant app this means batches use the
    | tenant connection during tenancy and the central connection otherwise.
    |
    */

    'connection' => null,

];
