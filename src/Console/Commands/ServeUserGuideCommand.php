<?php
declare(strict_types=1);
namespace Console\Commands;

use Console\Console;
use Console\ConsoleCommand;
use Console\Shell\Shell;
use Symfony\Component\Console\Input\InputOption;

/**
 * Performs the command for serving the Jekyll user guide locally.
 * More information can be found <a href="https://chapmancbvcu.github.io/chappy-php-starter/console#local-servers">here</a>.
 */
class ServeUserGuideCommand extends ConsoleCommand {
    /**
     * Configures the command.
     */
    protected function configure(): void
    {
        $this
            ->setName('serve:docs')
            ->setDescription('Serves the user guide locally using Jekyll')
            ->setHelp('Run php console serve:docs --host=127.0.0.1 --port=4000 to serve the user guide')
            ->addOption('host', null, InputOption::VALUE_OPTIONAL, 'Host address', '127.0.0.1')
            ->addOption('port', null, InputOption::VALUE_OPTIONAL, 'Port number', 4000);
    }

    /**
     * Executes the command.
     */
    protected function handle(): int
    {
        $host = $this->getOption('host') ?: '127.0.0.1';
        if($host) {
            $message = "Enter name/IP Address for host";
            Console::argOptionValidate($host, $message, $this->question(), ['required'], true);
        }

        $port = (string)$this->getOption('port') ?: 4000;
        if($port) {
            $message = "Enter value for an unused port";
            Console::argOptionValidate($port, $message, $this->question(), ['integer', 'required',  "isPortUsed:$host"], true);
        }

        if (!is_dir('docs')) {
            $this->output->writeln('<error>User guide directory not found: docs</error>');
            return self::FAILURE;
        }

        $this->output->writeln("<info>Starting Jekyll server at http://{$host}:{$port}</info>");
        $this->output->writeln("<info>Press Ctrl+C to stop the server.</info>");

        // Serve the Jekyll site from the `docs` directory
        return Shell::interactive()
            ->path('docs')
            ->forever()
            ->quiet()
            ->run(['bundle', 'exec', 'jekyll', 'serve', "--host={$host}", "--port={$port}"])
            ->status();
    }
}
