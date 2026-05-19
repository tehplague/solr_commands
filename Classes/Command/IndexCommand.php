<?php

declare(strict_types=1);

namespace Networkteam\SolrCommands\Command;

use ApacheSolrForTypo3\Solr\Domain\Index\IndexService;
use ApacheSolrForTypo3\Solr\Domain\Site\SiteRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class IndexCommand extends Command
{
    public function __construct(
        private readonly SiteRepository $siteRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setDescription('Index documents of all sites')
            ->addArgument('rootpage', InputArgument::OPTIONAL, 'Site root page id', '*')
            ->addArgument('limit', InputArgument::OPTIONAL, 'Limit documents per site');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rootpage = $input->getArgument('rootpage') ?? '*';
        if ($rootpage === '*') {
            $sites = $this->siteRepository->getAvailableSites();
        } else {
            $site = $this->siteRepository->getSiteByPageId((int)$rootpage);
            $sites = $site ? [$site] : [];
        }

        $limitArg = (int)($input->getArgument('limit') ?? 0);
        $limit = $limitArg > 0 ? $limitArg : PHP_INT_MAX;

        $oneTaskFailed = false;
        foreach ($sites as $site) {
            if ($output->isVerbose()) {
                $output->writeln(sprintf(
                    'Indexing %s (Root page %d)',
                    $site->getTypo3SiteObject()->getBase(),
                    $site->getRootPageId(),
                ));
            }

            $indexService = GeneralUtility::makeInstance(IndexService::class, $site);
            if (!$indexService->indexItems($limit)) {
                $oneTaskFailed = true;
                $output->writeln(sprintf('Failed indexing site %d', $site->getRootPageId()));
            }
        }

        return $oneTaskFailed ? Command::FAILURE : Command::SUCCESS;
    }
}
