<?php

namespace App\Console\Commands;

use App\Enums\AccessLevel;
use App\Enums\ChineseZodiacAnimal;
use App\Enums\Language;
use App\Enums\WesternZodiacSign;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportPredictions extends Command
{
    protected $signature = 'predictions:import {file : CSV file} {--dry-run : Validate only, write nothing}';

    protected $description = 'Import real predictions from a CSV (header: prediction_date,western_zodiac_sign,chinese_zodiac_animal,language,access_level,title,prediction_text). Existing rows are updated.';

    public function handle(): int
    {
        $path = $this->argument('file');

        if (! is_file($path) || ! ($fh = fopen($path, 'r'))) {
            $this->error("Cannot read {$path}");

            return self::FAILURE;
        }

        $header = fgetcsv($fh);
        $required = ['prediction_date', 'western_zodiac_sign', 'chinese_zodiac_animal', 'language', 'access_level', 'prediction_text'];

        if (! $header || array_diff($required, $header)) {
            $this->error('Header must contain: '.implode(',', $required).' (title is optional)');

            return self::FAILURE;
        }

        $valid = [
            'western_zodiac_sign' => array_column(WesternZodiacSign::cases(), 'value'),
            'chinese_zodiac_animal' => array_column(ChineseZodiacAnimal::cases(), 'value'),
            'language' => array_column(Language::cases(), 'value'),
            'access_level' => array_column(AccessLevel::cases(), 'value'),
        ];

        $rows = [];
        $errors = [];
        $line = 1;
        $now = now()->toDateTimeString();

        while (($cols = fgetcsv($fh)) !== false) {
            $line++;

            if ($cols === [null]) {
                continue; // blank line
            }

            if (count($cols) !== count($header)) {
                $errors[] = "line {$line}: wrong number of columns";
                continue;
            }

            $r = array_combine($header, $cols);
            $r = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $r);

            $bad = null;
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $r['prediction_date']) || ! checkdate((int) substr($r['prediction_date'], 5, 2), (int) substr($r['prediction_date'], 8, 2), (int) substr($r['prediction_date'], 0, 4))) {
                $bad = 'bad prediction_date';
            }
            foreach ($valid as $col => $allowed) {
                if (! in_array($r[$col], $allowed, true)) {
                    $bad = "bad {$col} '{$r[$col]}'";
                }
            }
            if ($r['prediction_text'] === '') {
                $bad = 'empty prediction_text';
            }

            if ($bad) {
                $errors[] = "line {$line}: {$bad}";
                continue;
            }

            $rows[] = [
                'prediction_date' => $r['prediction_date'],
                'western_zodiac_sign' => $r['western_zodiac_sign'],
                'chinese_zodiac_animal' => $r['chinese_zodiac_animal'],
                'language' => $r['language'],
                'access_level' => $r['access_level'],
                'title' => ($r['title'] ?? '') !== '' ? $r['title'] : null,
                'prediction_text' => $r['prediction_text'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        fclose($fh);

        foreach (array_slice($errors, 0, 20) as $e) {
            $this->warn($e);
        }

        if ($errors) {
            $this->error(count($errors).' invalid line(s); nothing was imported.');

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->info(count($rows).' row(s) are valid (dry run, nothing written).');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($rows) {
            foreach (array_chunk($rows, 250) as $chunk) {
                DB::table('predictions')->upsert(
                    $chunk,
                    ['prediction_date', 'western_zodiac_sign', 'chinese_zodiac_animal', 'language', 'access_level'],
                    ['title', 'prediction_text', 'updated_at']
                );
            }
        });

        $this->info(count($rows).' prediction(s) imported.');

        return self::SUCCESS;
    }
}
