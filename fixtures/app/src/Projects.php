<?php

declare(strict_types=1);

namespace App;

use App\Dto\Frontend\ActivityList;
use App\Dto\Frontend\ProjectView;
use App\Dto\Preferences;
use App\Dto\SearchProjects;
use App\Dto\SearchResults;
use PDO;
use PDOStatement;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class Projects
{
    private readonly PDO $db;
    private int $activityLoads = 0;

    public function __construct(string $database)
    {
        // Browser journeys opt into disposable storage without touching the demo database.
        $override = getenv('LIAISON_PROJECTS_DATABASE');
        $database = $override === false || $override === '' ? $database : $override;
        $this->db = new PDO('sqlite:' . $database);
        $this->db->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS projects (id TEXT PRIMARY KEY, name TEXT NOT NULL);
            INSERT OR IGNORE INTO projects (id, name) VALUES ('42', 'Orchard'), ('43', 'Grove');
            CREATE TABLE IF NOT EXISTS covers (id TEXT PRIMARY KEY, url TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS preferences (username TEXT PRIMARY KEY, compact INTEGER NOT NULL);
            SQL);
    }

    private function prepare(string $sql): PDOStatement
    {
        return $this->db->prepare($sql) ?: throw new \RuntimeException('Cannot prepare project query.');
    }

    /** @return list<ProjectView> */
    public function all(): array
    {
        $query = $this->prepare('SELECT id, name FROM projects ORDER BY id');
        $query->execute();

        /** @var list<array{id: string, name: string}> $rows */
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        $projects = [];
        foreach ($rows as $row) {
            $projects[] = new ProjectView($row['id'], $row['name']);
        }
        return $projects;
    }

    public function visibleProject(string $id): ProjectView
    {
        $query = $this->prepare('SELECT name FROM projects WHERE id = ?');
        $query->execute([$id]);
        $name = $query->fetchColumn();
        if (!is_string($name)) {
            throw new NotFoundHttpException('Project not found.');
        }

        return new ProjectView($id, $name);
    }

    public function rename(string $id, string $name): void
    {
        $query = $this->prepare('UPDATE projects SET name = ? WHERE id = ?');
        $query->execute([trim($name), $id]);
        if ($query->rowCount() === 0) {
            throw new NotFoundHttpException('Project not found.');
        }
    }

    /** The image as a data URL, so the demo needs no file storage. */
    public function cover(string $id): ?string
    {
        $query = $this->prepare('SELECT url FROM covers WHERE id = ?');
        $query->execute([$id]);
        $url = $query->fetchColumn();

        return is_string($url) ? $url : null;
    }

    public function saveCover(string $id, UploadedFile $file): void
    {
        $url = "data:{$file->getMimeType()};base64," . base64_encode($file->getContent());
        $this->prepare('INSERT OR REPLACE INTO covers (id, url) VALUES (?, ?)')->execute([$id, $url]);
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
        $query = $this->prepare('SELECT compact FROM preferences WHERE username = ?');
        $query->execute([$username]);

        return (bool) $query->fetchColumn();
    }

    public function savePreferences(string $username, bool $compact): Preferences
    {
        $query = $this->prepare('INSERT OR REPLACE INTO preferences (username, compact) VALUES (?, ?)');
        $query->execute([$username, (int) $compact]);

        return new Preferences($compact);
    }
}
