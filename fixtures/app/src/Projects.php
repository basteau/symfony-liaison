<?php

declare(strict_types=1);

namespace App;

use App\Dto\Frontend\ActivityList;
use App\Dto\Frontend\ProjectView;
use App\Dto\Preferences;
use App\Dto\SearchProjects;
use App\Dto\SearchResults;
use PDO;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class Projects
{
    private readonly PDO $db;
    private int $activityLoads = 0;

    public function __construct(string $database)
    {
        $this->db = new PDO('sqlite:' . $database);
        $this->db->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS projects (id TEXT PRIMARY KEY, name TEXT NOT NULL);
            INSERT OR IGNORE INTO projects (id, name) VALUES ('42', 'Orchard'), ('43', 'Grove');
            CREATE TABLE IF NOT EXISTS preferences (username TEXT PRIMARY KEY, compact INTEGER NOT NULL);
            SQL);
    }

    /** @return list<ProjectView> */
    public function all(): array
    {
        $query = $this->db->prepare('SELECT id, name FROM projects ORDER BY id');
        $query->execute();

        return array_map(
            static fn(array $row): ProjectView => new ProjectView($row['id'], $row['name']),
            $query->fetchAll(PDO::FETCH_ASSOC),
        );
    }

    public function visibleProject(string $id): ProjectView
    {
        $query = $this->db->prepare('SELECT name FROM projects WHERE id = ?');
        $query->execute([$id]);
        $name = $query->fetchColumn();
        if ($name === false) {
            throw new NotFoundHttpException('Project not found.');
        }

        return new ProjectView($id, $name);
    }

    public function rename(string $id, string $name): void
    {
        $query = $this->db->prepare('UPDATE projects SET name = ? WHERE id = ?');
        $query->execute([trim($name), $id]);
        if ($query->rowCount() === 0) {
            throw new NotFoundHttpException('Project not found.');
        }
    }

    public function searchVisible(SearchProjects $query): SearchResults
    {
        return new SearchResults(array_values(array_filter(
            $this->all(),
            static fn(ProjectView $project): bool => stripos($project->name, $query->q) !== false,
        )));
    }

    public function activity(string $id): ActivityList
    {
        ++$this->activityLoads;

        return new ActivityList(['Created project ' . $id]);
    }

    public function activityLoads(): int
    {
        return $this->activityLoads;
    }

    public function isCompact(string $username): bool
    {
        $query = $this->db->prepare('SELECT compact FROM preferences WHERE username = ?');
        $query->execute([$username]);

        return (bool) $query->fetchColumn();
    }

    public function savePreferences(string $username, bool $compact): Preferences
    {
        $query = $this->db->prepare('INSERT OR REPLACE INTO preferences (username, compact) VALUES (?, ?)');
        $query->execute([$username, (int) $compact]);

        return new Preferences($compact);
    }
}
