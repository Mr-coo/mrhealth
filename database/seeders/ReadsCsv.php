<?php

namespace Database\Seeders;

trait ReadsCsv
{
    /** Read database/seeders/data/{file} into a list of header-keyed rows. */
    protected function rows(string $file): array
    {
        $handle = fopen(database_path('seeders/data/'.$file), 'r');
        $header = fgetcsv($handle, escape: '');
        $rows = [];
        while (($line = fgetcsv($handle, escape: '')) !== false) {
            if ($line !== [null]) {
                $rows[] = array_combine($header, $line);
            }
        }
        fclose($handle);

        return $rows;
    }
}
