<?php

namespace App\Commands;

use CodeIgniter\CLI\CLI;
use CodeIgniter\I18n\Time;

/**
 * For the scheduled commands: each line goes to the console and to the command's own log file,
 * writable/logs/$jobLog, so the cron line needs no ">> file" (Plesk's "Run a PHP script" tasks can't redirect).
 * The folder and the file are created when missing. A log that can't be written never fails the job.
 * Every line starts with the UTC time.
 */
trait WritesJobLog
{
    protected function say(string $message): void
    {
        $line = $this->stamp($message);
        CLI::write($line);
        $this->appendJobLog($line);
    }

    protected function fail(string $message): void
    {
        $line = $this->stamp($message);
        CLI::error($line);
        $this->appendJobLog($line);
    }

    /**
     * The command's log file; $jobLog names it, e.g. 'tracker-process.log'.
     */
    protected function jobLogPath(): string
    {
        return WRITEPATH . 'logs/' . $this->jobLog;
    }

    private function stamp(string $message): string
    {
        return Time::now('UTC')->toDateTimeString() . ' UTC ' . $message;
    }

    private function appendJobLog(string $line): void
    {
        $path = $this->jobLogPath();
        $dir  = dirname($path);
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            log_message('warning', 'Could not create the job log folder {dir}', ['dir' => $dir]);

            return;
        }
        if (! is_file($path) && ! @touch($path)) {
            log_message('warning', 'Could not create the job log {path}', ['path' => $path]);

            return;
        }
        if (@file_put_contents($path, $line . PHP_EOL, FILE_APPEND | LOCK_EX) === false) {
            log_message('warning', 'Could not write to the job log {path}', ['path' => $path]);
        }
    }
}
