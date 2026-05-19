<?php

declare(strict_types=1);

namespace Networkteam\SolrCommands\Command;

use ApacheSolrForTypo3\Solr\ConnectionManager;
use ApacheSolrForTypo3\Solr\Domain\Site\Site;
use ApacheSolrForTypo3\Solr\Domain\Site\SiteRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class ClearIndexCommand extends Command
{
    public function __construct(
        private readonly SiteRepository $siteRepository,
        private readonly ConnectionManager $connectionManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setDescription('Clear index')
            ->addArgument('rootpage', InputArgument::REQUIRED, 'The root page id')
            ->addArgument('type', InputArgument::OPTIONAL, 'A type. Normally a table name');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $site = $this->siteRepository->getSiteByPageId((int)$input->getArgument('rootpage'));
        if (!$site instanceof Site) {
            $output->writeln('Site not found');
            return Command::FAILURE;
        }

        foreach ($this->connectionManager->getConnectionsBySite($site) as $connection) {
            if ($type = $input->getArgument('type')) {
                $connection->getWriteService()->deleteByType($type);
            } else {
                $connection->getWriteService()->deleteByQuery('*:*');
            }
            $connection->getWriteService()->commit();
        }

        return Command::SUCCESS;
    }
}
