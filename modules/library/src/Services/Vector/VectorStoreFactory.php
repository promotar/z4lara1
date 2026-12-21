<?php

namespace Modules\Library\Services\Vector;

use Modules\Library\Support\IngestSettings;

final class VectorStoreFactory
{
    public function __construct(private readonly IngestSettings $settings) {}

    public function make(): VectorStore
    {
        $config = $this->settings->current();
        $driver = (string) ($config['vector_driver'] ?? 'bridge');

        if ($driver === 'bridge') {
            $url = trim((string) ($config['vector_bridge_url'] ?? ''));
            if ($url === '') {
                return new NullVectorStore();
            }

            return new BridgeVectorStore($url, $this->settings->vectorToken());
        }

        return new NullVectorStore();
    }

    public function collection(): string
    {
        return (string) ($this->settings->current()['vector_collection'] ?? 'library');
    }
}
