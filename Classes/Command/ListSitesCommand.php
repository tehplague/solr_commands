<?php

declare(strict_types=1);

namespace Networkteam\SolrCommands\Command;

use ApacheSolrForTypo3\Solr\Domain\Site\Site;
use ApacheSolrForTypo3\Solr\Domain\Site\SiteRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class ListSitesCommand extends Command
{
    public function __construct(
        private readonly SiteRepository $siteRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setDescription('List sites');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $sites = $this->siteRepository->getAvailableSites();
        usort($sites, static function (Site $a, Site $b) {
            return strcmp($a->getLabel(), $b->getLabel());
        });
        foreach ($sites as $site) {
            $output->writeln($site->getLabel());
        }

        return Command::SUCCESS;
    }
}
