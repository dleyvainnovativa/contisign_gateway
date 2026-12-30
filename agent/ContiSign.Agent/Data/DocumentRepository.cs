using Microsoft.Data.Sqlite;

namespace ContiSign.Agent.Data;

/// <summary>CRUD over the local tracking table. All access serialized via the DB gate.</summary>
public sealed class DocumentRepository
{
    private readonly LocalDatabase _db;

    public DocumentRepository(LocalDatabase db) => _db = db;

    public bool ExistsBySource(string sourcePath)
    {
        lock (_db.Gate)
        {
            using var cmd = _db.Connection.CreateCommand();
            cmd.CommandText = "SELECT 1 FROM documents WHERE source_path = $p LIMIT 1";
            cmd.Parameters.AddWithValue("$p", sourcePath);
            return cmd.ExecuteScalar() is not null;
        }
    }

    public void Insert(TrackedDocument d)
    {
        lock (_db.Gate)
        {
            using var cmd = _db.Connection.CreateCommand();
            cmd.CommandText = """
                INSERT OR IGNORE INTO documents
                (uuid, source_path, original_filename, relative_path, current_path, sha256,
                 file_size, extension, state, server_status, external_document_id, attempts,
                 last_error, created_at, updated_at)
                VALUES ($uuid,$src,$name,$rel,$cur,$sha,$size,$ext,$state,NULL,NULL,0,NULL,$ca,$ua)
                """;
            cmd.Parameters.AddWithValue("$uuid", d.Uuid);
            cmd.Parameters.AddWithValue("$src", d.SourcePath);
            cmd.Parameters.AddWithValue("$name", d.OriginalFilename);
            cmd.Parameters.AddWithValue("$rel", (object?)d.RelativePath ?? DBNull.Value);
            cmd.Parameters.AddWithValue("$cur", d.CurrentPath);
            cmd.Parameters.AddWithValue("$sha", (object?)d.Sha256 ?? DBNull.Value);
            cmd.Parameters.AddWithValue("$size", d.FileSize);
            cmd.Parameters.AddWithValue("$ext", d.Extension);
            cmd.Parameters.AddWithValue("$state", d.State.ToString());
            cmd.Parameters.AddWithValue("$ca", d.CreatedAt.ToString("o"));
            cmd.Parameters.AddWithValue("$ua", d.UpdatedAt.ToString("o"));
            cmd.ExecuteNonQuery();
        }
    }

    public List<TrackedDocument> GetByState(LocalDocumentState state, int limit)
        => Query("SELECT * FROM documents WHERE state = $s ORDER BY created_at LIMIT $l",
            ("$s", state.ToString()), ("$l", limit));

    public List<TrackedDocument> GetForStatusCheck(int limit)
        => Query("SELECT * FROM documents WHERE state IN ('Submitted','AwaitingResult') ORDER BY updated_at LIMIT $l",
            ("$l", limit));

    public void Update(TrackedDocument d)
    {
        lock (_db.Gate)
        {
            using var cmd = _db.Connection.CreateCommand();
            cmd.CommandText = """
                UPDATE documents SET current_path=$cur, sha256=$sha, file_size=$size, state=$state,
                    server_status=$ss, external_document_id=$ext, attempts=$att, last_error=$err,
                    updated_at=$ua
                WHERE uuid=$uuid
                """;
            cmd.Parameters.AddWithValue("$cur", d.CurrentPath);
            cmd.Parameters.AddWithValue("$sha", (object?)d.Sha256 ?? DBNull.Value);
            cmd.Parameters.AddWithValue("$size", d.FileSize);
            cmd.Parameters.AddWithValue("$state", d.State.ToString());
            cmd.Parameters.AddWithValue("$ss", (object?)d.ServerStatus ?? DBNull.Value);
            cmd.Parameters.AddWithValue("$ext", (object?)d.ExternalDocumentId ?? DBNull.Value);
            cmd.Parameters.AddWithValue("$att", d.Attempts);
            cmd.Parameters.AddWithValue("$err", (object?)d.LastError ?? DBNull.Value);
            cmd.Parameters.AddWithValue("$ua", DateTime.UtcNow.ToString("o"));
            cmd.Parameters.AddWithValue("$uuid", d.Uuid);
            cmd.ExecuteNonQuery();
        }
    }

    /// <summary>Heartbeat counters: (pending local, awaiting result).</summary>
    public (int pending, int awaiting) Counts()
    {
        lock (_db.Gate)
        {
            using var cmd = _db.Connection.CreateCommand();
            cmd.CommandText = """
                SELECT
                  SUM(CASE WHEN state IN ('Detected','Submitting') THEN 1 ELSE 0 END),
                  SUM(CASE WHEN state IN ('Submitted','AwaitingResult') THEN 1 ELSE 0 END)
                FROM documents
                """;
            using var r = cmd.ExecuteReader();
            return r.Read()
                ? (r.IsDBNull(0) ? 0 : r.GetInt32(0), r.IsDBNull(1) ? 0 : r.GetInt32(1))
                : (0, 0);
        }
    }

    /// <summary>Crash recovery: a document left mid-upload returns to Detected (re-submit is idempotent server-side).</summary>
    public int ResetSubmitting()
    {
        lock (_db.Gate)
        {
            using var cmd = _db.Connection.CreateCommand();
            cmd.CommandText = "UPDATE documents SET state='Detected', updated_at=$ua WHERE state='Submitting'";
            cmd.Parameters.AddWithValue("$ua", DateTime.UtcNow.ToString("o"));
            return cmd.ExecuteNonQuery();
        }
    }

    private List<TrackedDocument> Query(string sql, params (string, object)[] args)
    {
        lock (_db.Gate)
        {
            using var cmd = _db.Connection.CreateCommand();
            cmd.CommandText = sql;
            foreach (var (k, v) in args) cmd.Parameters.AddWithValue(k, v);

            using var r = cmd.ExecuteReader();
            var list = new List<TrackedDocument>();
            while (r.Read()) list.Add(Map(r));
            return list;
        }
    }

    private static TrackedDocument Map(SqliteDataReader r) => new()
    {
        Uuid = r.GetString(r.GetOrdinal("uuid")),
        SourcePath = r.GetString(r.GetOrdinal("source_path")),
        OriginalFilename = r.GetString(r.GetOrdinal("original_filename")),
        RelativePath = GetNullableString(r, "relative_path") ?? "",
        CurrentPath = GetNullableString(r, "current_path") ?? "",
        Sha256 = GetNullableString(r, "sha256"),
        FileSize = r.GetInt64(r.GetOrdinal("file_size")),
        Extension = r.GetString(r.GetOrdinal("extension")),
        State = Enum.Parse<LocalDocumentState>(r.GetString(r.GetOrdinal("state"))),
        ServerStatus = GetNullableString(r, "server_status"),
        ExternalDocumentId = GetNullableString(r, "external_document_id"),
        Attempts = r.GetInt32(r.GetOrdinal("attempts")),
        LastError = GetNullableString(r, "last_error"),
        CreatedAt = DateTime.Parse(r.GetString(r.GetOrdinal("created_at"))),
        UpdatedAt = DateTime.Parse(r.GetString(r.GetOrdinal("updated_at"))),
    };

    private static string? GetNullableString(SqliteDataReader r, string col)
    {
        var i = r.GetOrdinal(col);
        return r.IsDBNull(i) ? null : r.GetString(i);
    }
}
