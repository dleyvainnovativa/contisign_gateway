using ContiSign.Agent.Configuration;
using Microsoft.Data.Sqlite;
using Microsoft.Extensions.Options;

namespace ContiSign.Agent.Data;

/// <summary>
/// Owns the single SQLite connection and schema. Connections are not thread-safe,
/// so DocumentRepository serializes access with <see cref="Gate"/> — ample for an
/// agent's volume and far simpler than a pool.
/// </summary>
public sealed class LocalDatabase : IDisposable
{
    public SqliteConnection Connection { get; }
    public object Gate { get; } = new();

    public LocalDatabase(IOptions<AgentOptions> options)
    {
        var dir = options.Value.DataDirectory;
        Directory.CreateDirectory(dir);
        var path = Path.Combine(dir, "tracking.db");

        Connection = new SqliteConnection($"Data Source={path}");
        Connection.Open();

        using var pragma = Connection.CreateCommand();
        pragma.CommandText = "PRAGMA journal_mode=WAL; PRAGMA synchronous=NORMAL;";
        pragma.ExecuteNonQuery();

        using var create = Connection.CreateCommand();
        create.CommandText = """
            CREATE TABLE IF NOT EXISTS documents (
                uuid                  TEXT PRIMARY KEY,
                source_path           TEXT NOT NULL,
                original_filename     TEXT NOT NULL,
                relative_path         TEXT,
                current_path          TEXT,
                sha256                TEXT,
                file_size             INTEGER DEFAULT 0,
                extension             TEXT DEFAULT 'pdf',
                state                 TEXT NOT NULL,
                server_status         TEXT,
                external_document_id  TEXT,
                attempts              INTEGER DEFAULT 0,
                last_error            TEXT,
                created_at            TEXT NOT NULL,
                updated_at            TEXT NOT NULL
            );
            CREATE INDEX IF NOT EXISTS idx_documents_state ON documents(state);
            CREATE UNIQUE INDEX IF NOT EXISTS idx_documents_source ON documents(source_path);
            """;
        create.ExecuteNonQuery();
    }

    public void Dispose() => Connection.Dispose();
}
