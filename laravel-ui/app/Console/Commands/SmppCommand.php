<?php

namespace App\Console\Commands;

use App\Services\ConnectorService;
use App\Services\SmppTesterService;
use App\Services\SmsService;
use Illuminate\Console\Command;

class SmppCommand extends Command
{
    protected $signature = 'smpp:cli
        {action : list|test-tcp|test-bind|send|history}
        {--cid= : Connector ID}
        {--host= : SMSC host}
        {--port= : SMSC port}
        {--sender= : Sender ID}
        {--to= : Recipient mobile}
        {--content= : Message content}';

    protected $description = 'Manage and test Jasmin SMPP connectors from Laravel Artisan';

    public function handle(
        ConnectorService $connectors,
        SmppTesterService $tester,
        SmsService $sms
    ): int {
        $action = $this->argument('action');
        $result = match ($action) {
            'list' => $connectors->listConnectors(),
            'test-tcp' => $tester->testTcp((string) $this->option('host'), $this->option('port')),
            'test-bind' => $tester->testJasminConnectorBind((string) $this->option('cid')),
            'send' => $sms->sendTestSms(
                (string) $this->option('cid'),
                (string) $this->option('sender'),
                (string) $this->option('to'),
                (string) $this->option('content')
            ),
            'history' => $sms->listSmsHistory(),
            default => throw new \InvalidArgumentException("Unknown action: {$action}"),
        };

        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        return self::SUCCESS;
    }
}
