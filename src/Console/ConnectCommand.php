<?php

namespace PayHook\Laravel\Console;

use Illuminate\Console\Command;
use InvalidArgumentException;
use LogicException;
use PayHook\Laravel\PayHookManager;

class ConnectCommand extends Command
{
    protected $signature = 'payhook:connect
        {--name= : Nama yang tampil di aplikasi PayHook (default: APP_NAME)}
        {--text : Tampilkan kodenya sebagai teks, bukan QR}';

    protected $description = 'Tampilkan QR untuk menghubungkan aplikasi PayHook (memuat token dan secret)';

    public function handle(PayHookManager $payhook): int
    {
        try {
            $code = $payhook->connectCode($this->option('name') ?: null);
            $output = $this->option('text') ? $code->toJson() : $code->toTerminal();
        } catch (InvalidArgumentException|LogicException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->output->writeln($output, \Symfony\Component\Console\Output\OutputInterface::OUTPUT_RAW);
        $this->line('Di aplikasi PayHook: Webhook > Hubungkan lewat QR. Kode ini memuat token dan secret, jangan dibagikan.');

        return self::SUCCESS;
    }
}
