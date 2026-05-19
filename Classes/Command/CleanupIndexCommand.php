<?php

declare(strict_types=1);

namespace Networkteam\SolrCommands\Command;

use ApacheSolrForTypo3\Solr\ConnectionManager;
use ApacheSolrForTypo3\Solr\Domain\Search\Query\Query;
use ApacheSolrForTypo3\Solr\Domain\Site\SiteRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class CleanupIndexCommand extends Command
{
    public function __construct(
        private readonly SiteRepository $siteRepository,
        private readonly ConnectionManager $connectionManager,
        private readonly ConnectionPool $connectionPool,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setDescription('Delete documents in index which are not in the index queue');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rootPageItemTypeMap = $this->getRootPageItemTypeMap();

        foreach ($rootPageItemTypeMap as $item) {
            $rootPage = $item['root'];
            $itemType = $item['item_type'];

            $site = $this->siteRepository->getSiteByPageId($rootPage);
            if (!$site) {
                continue;
            }

            $indexQueueItems = $this->getItemsByRootPageAndType($rootPage, $itemType);
            $solrServers = $this->connectionManager->getConnectionsBySite($site);

            $query = GeneralUtility::makeInstance(Query::class);
            $query->setQuery(sprintf('type:%s AND siteHash:%s', $itemType, $site->getSiteHash()));
            $query->setFields(['uid']);

            foreach ($solrServers as $server) {
                $response = $server->getReadService()->search($query);
                $numFound = $response->getParsedData()?->response?->numFound ?? 0;
                if ($numFound == 0) {
                    continue;
                }

                $documentUidsToDelete = [];
                $i = 0;
                $pages = (int)ceil($numFound / 1000);
                while ($i <= $pages) {
                    $query->addParam('start', $i * 1000);
                    $query->addParam('rows', 1000);
                    $response = $server->getReadService()->search($query);

                    $documents = $response->getParsedData()?->response?->docs ?? [];
                    foreach ($documents as $document) {
                        $uid = $document->getFields()['uid'];
                        if (!in_array($uid, $indexQueueItems)) {
                            $documentUidsToDelete[] = $uid;
                        }
                    }

                    $i++;
                }

                foreach ($documentUidsToDelete as $uid) {
                    if ($output->isVerbose()) {
                        $output->writeln(sprintf('Deleting uid:%d (type: %s, root page: %d)', $uid, $itemType, $rootPage));
                    }
                    $server->getWriteService()->deleteByQuery(sprintf(
                        'type:%s AND siteHash:%s AND uid:%s',
                        $itemType,
                        $site->getSiteHash(),
                        $uid,
                    ));
                }

                $server->getWriteService()->commit();
            }
        }

        return Command::SUCCESS;
    }

    private function getRootPageItemTypeMap(): array
    {
        return $this->connectionPool
            ->getQueryBuilderForTable('tx_solr_indexqueue_item')
            ->select('root', 'item_type')
            ->from('tx_solr_indexqueue_item')
            ->groupBy('root', 'item_type')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    private function getItemsByRootPageAndType(int $rootPage, string $type): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tx_solr_indexqueue_item');
        return $queryBuilder
            ->select('item_uid')
            ->from('tx_solr_indexqueue_item')
            ->where(
                $queryBuilder->expr()->eq('root', $queryBuilder->createNamedParameter($rootPage, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('item_type', $queryBuilder->createNamedParameter($type)),
            )
            ->executeQuery()
            ->fetchFirstColumn();
    }
}
