<?php

declare(strict_types=1);

namespace Networkteam\SolrCommands\Command;

use ApacheSolrForTypo3\Solr\Domain\Index\Queue\QueueInitializationService;
use ApacheSolrForTypo3\Solr\Domain\Site\SiteRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class InitializeIndexQueueCommand extends Command
{
    public function __construct(
        private readonly SiteRepository $siteRepository,
        private readonly QueueInitializationService $queueInitializationService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setDescription('Initialize index queue by type and site')
            ->addArgument('rootpage', InputArgument::OPTIONAL, 'Site root page id', '*')
            ->addArgument('type', InputArgument::OPTIONAL, 'List of indexing configurations. Leave empty for all');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rootpage = $input->getArgument('rootpage') ?? '*';
        if ($rootpage !== '*') {
            $site = $this->siteRepository->getSiteByPageId((int)$rootpage);
            $sites = $site ? [$site] : [];
        } else {
            $sites = $this->siteRepository->getAvailableSites();
        }

        $indexingConfigurations = GeneralUtility::trimExplode(',', $input->getArgument('type') ?? '*');

        $failed = false;
        foreach ($sites as $site) {
            $initializationStatus = $this->queueInitializationService->initializeBySiteAndIndexConfigurations(
                $site,
                $indexingConfigurations,
            );

            foreach ($initializationStatus as $name => $status) {
                if ($status === false) {
                    $failed = true;
                    $output->writeln(sprintf('Failed for configuration %s', $name));
                }
            }
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
