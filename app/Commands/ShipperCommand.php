<?php

declare(strict_types=1);

namespace App\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

abstract class ShipperCommand extends Command
{
    /**
     * Redact HTTP URL user information at the display boundary only.
     * Providers must still redact other secret forms in their own output.
     *
     * @param string $string
     * @param 'info'|'comment'|'question'|'error'|'warn'|'alert'|null $style
     * @param 'v'|'vv'|'vvv'|'quiet'|'normal'|OutputInterface::VERBOSITY_*|null $verbosity
     */
    public function line($string, $style = null, $verbosity = null): void
    {
        parent::line($this->redactUrlCredentials($string), $style, $verbosity);
    }

    protected function redactUrlCredentials(string $text): string
    {
        return \preg_replace('~(https?://)[^/\s<>"?#]*@~i', '$1[redacted]@', $text)
            ?? '[Output withheld: URL credential redaction failed.]';
    }

    protected function reportCancelled(string $message): void
    {
        if ($this->cancelledExitCode() === self::SUCCESS) {
            $this->warn($message);

            return;
        }

        $this->error($message.' Confirmation is not possible without a terminal. Review the plan and use --force to proceed.');
    }

    /**
     * Declining a prompt is a normal outcome, but without a terminal nobody
     * could answer, so the requested work was skipped.
     */
    protected function cancelledExitCode(): int
    {
        // Symfony also switches to non-interactive when the prompt reaches the end of the input.
        return $this->input->isInteractive() ? self::SUCCESS : self::FAILURE;
    }
}
