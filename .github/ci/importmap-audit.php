<?php

/**
 * `bin/console importmap:audit`, with a GitHub token.
 *
 * The console command reads GitHub's advisory API anonymously, and can't be given a token: GitHub then
 * counts the requests per IP address, and an Actions runner shares its own, often over the limit
 * (403, nothing audited). This runs the same command, from the same importmap.php, with the token of
 * the GITHUB_TOKEN environment variable, sent to api.github.com only. Without it, it reads the API
 * anonymously, like the console command.
 *
 * Exit code: 0 when no vulnerability is known, 1 when there is one or when the API can't be read.
 *
 *   php .github/ci/importmap-audit.php [importmap.php]
 */

declare(strict_types=1);

use Symfony\Component\AssetMapper\Command\ImportMapAuditCommand;
use Symfony\Component\AssetMapper\ImportMap\ImportMapAuditor;
use Symfony\Component\AssetMapper\ImportMap\ImportMapConfigReader;
use Symfony\Component\AssetMapper\ImportMap\RemotePackageStorage;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\ScopingHttpClient;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';

$client = HttpClient::create();
$token = (string) getenv('GITHUB_TOKEN');
if ('' !== $token) {
    $client = new ScopingHttpClient($client, ['https://api\.github\.com/' => ['auth_bearer' => $token]]);
}

$reader = new ImportMapConfigReader($argv[1] ?? $root.'/importmap.php', new RemotePackageStorage($root.'/assets/vendor'));

$application = new Application();
$application->addCommand(new ImportMapAuditCommand(new ImportMapAuditor($reader, $client)));
$application->run(new ArrayInput(['command' => 'importmap:audit']));
