<?php
declare(strict_types=1);
/**
 * Child panels: copy service descriptions and average completion times from
 * the main panel onto the services that were imported from it.
 */

/**
 * Index the main panel's "services" API response by service id.
 * Returns [service id => ['desc' => string|null, 'average_time' => int|null]].
 */
function childPanelServiceImportIndex(array $apiServices): array
{
    $index = [];
    foreach ($apiServices as $service) {
        if (!is_array($service) || !isset($service['service']) || !is_numeric($service['service'])) continue;
        $average = $service['average_time'] ?? null;
        $index[(int) $service['service']] = [
            'desc' => isset($service['desc']) && is_string($service['desc']) ? $service['desc'] : null,
            'average_time' => is_numeric($average) && (int) $average >= 0 ? (int) $average : null,
        ];
    }
    return $index;
}

/**
 * Apply imported details to the child panel's services of one provider.
 * Returns ['matched' => n, 'descriptions' => n, 'average_times' => n].
 */
function childPanelServiceImportApply(PDO|LoggedPDO $conn, int $providerId, array $index, bool $descriptions, bool $averageTimes, string $defaultLanguage): array
{
    $stats = ['matched' => 0, 'descriptions' => 0, 'average_times' => 0];
    if ($providerId < 1 || (!$descriptions && !$averageTimes)) return $stats;
    $q = $conn->prepare('SELECT service_id, api_service, description_lang FROM services WHERE service_api = :p AND api_service > 0');
    $q->execute(['p' => $providerId]);
    $setDescription = $conn->prepare('UPDATE services SET service_description = :d, description_lang = :l WHERE service_id = :id');
    $setAverage = $conn->prepare('UPDATE services SET service_avg_seconds = :a WHERE service_id = :id');
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $remote = $index[(int) $row['api_service']] ?? null;
        if ($remote === null) continue;
        $stats['matched']++;
        if ($descriptions && $remote['desc'] !== null && trim($remote['desc']) !== '') {
            $localized = json_decode((string) ($row['description_lang'] ?? ''), true);
            if (!is_array($localized)) $localized = [];
            $localized[$defaultLanguage] = $remote['desc'];
            $setDescription->execute([
                'd' => $remote['desc'],
                'l' => json_encode($localized, JSON_UNESCAPED_UNICODE),
                'id' => (int) $row['service_id'],
            ]);
            $stats['descriptions']++;
        }
        if ($averageTimes) {
            // A missing remote average clears a stale imported value.
            $setAverage->bindValue('a', $remote['average_time'], $remote['average_time'] === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $setAverage->bindValue('id', (int) $row['service_id'], PDO::PARAM_INT);
            $setAverage->execute();
            if ($remote['average_time'] !== null) $stats['average_times']++;
        }
    }
    return $stats;
}
