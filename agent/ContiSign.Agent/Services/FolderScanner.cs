using System.Security.Cryptography;
using ContiSign.Agent.Data;
using ContiSign.Agent.Security;
using ContiSign.Agent.Configuration;
using Microsoft.Extensions.Hosting;
using Microsoft.Extensions.Logging;
using Microsoft.Extensions.Options;

namespace ContiSign.Agent.Services;

/// <summary>
/// Detects new documents. Uses a periodic incremental scan (the reliable
/// baseline) PLUS a FileSystemWatcher that just wakes the loop early — never
/// relying on watcher events alone, so missed events are still caught. A file is
/// only taken once it is complete (stable mtime + not locked).
/// </summary>
public sealed class FolderScanner : BackgroundService
{
    private readonly DocumentRepository _repo;
    private readonly ConfigService _config;
    private readonly CredentialStore _creds;
    private readonly AgentOptions _opts;
    private readonly ILogger<FolderScanner> _log;
    private readonly SemaphoreSlim _wake = new(0, 1);

    public FolderScanner(DocumentRepository repo, ConfigService config, CredentialStore creds,
        IOptions<AgentOptions> options, ILogger<FolderScanner> log)
    {
        _repo = repo;
        _config = config;
        _creds = creds;
        _opts = options.Value;
        _log = log;
    }

    protected override async Task ExecuteAsync(CancellationToken ct)
    {
        FileSystemWatcher? watcher = null;

        while (!ct.IsCancellationRequested)
        {
            var pending = _config.PendingFolder;

            if (_creds.IsEnrolled && !string.IsNullOrEmpty(pending) && Directory.Exists(pending))
            {
                watcher = EnsureWatcher(watcher, pending);
                try { Scan(pending); }
                catch (Exception e) { _log.LogError(e, "Scan failed for {Folder}.", pending); }
            }

            // Wait up to the scan interval, or wake early on a filesystem event.
            await WaitAsync(TimeSpan.FromSeconds(_config.ScanSeconds), ct);
        }

        watcher?.Dispose();
    }

    private void Scan(string pendingRoot)
    {
        var allowed = _config.Current.Limits.AllowedExtensions
            .Select(e => "." + e.TrimStart('.').ToLowerInvariant()).ToHashSet();

        foreach (var path in Directory.EnumerateFiles(pendingRoot, "*", SearchOption.AllDirectories))
        {
            if (!allowed.Contains(Path.GetExtension(path).ToLowerInvariant())) continue;
            if (_repo.ExistsBySource(path)) continue;
            if (!IsComplete(path)) continue;

            try
            {
                var info = new FileInfo(path);
                _repo.Insert(new TrackedDocument
                {
                    Uuid = Guid.NewGuid().ToString(),
                    SourcePath = path,
                    CurrentPath = path,
                    OriginalFilename = Path.GetFileName(path),
                    RelativePath = Path.GetRelativePath(pendingRoot, path),
                    Extension = Path.GetExtension(path).TrimStart('.').ToLowerInvariant(),
                    FileSize = info.Length,
                    Sha256 = ComputeSha256(path),
                    State = LocalDocumentState.Detected,
                });
            }
            catch (Exception e)
            {
                _log.LogWarning(e, "Could not register {Path} (still being written?).", path);
            }
        }
    }

    /// <summary>Stable modification time AND not locked by the writer.</summary>
    private bool IsComplete(string path)
    {
        try
        {
            var info = new FileInfo(path);
            if ((DateTime.UtcNow - info.LastWriteTimeUtc).TotalSeconds < _opts.FileStableSeconds)
                return false;
            using var _ = new FileStream(path, FileMode.Open, FileAccess.Read, FileShare.None);
            return true;
        }
        catch (IOException)
        {
            return false; // locked / still being written
        }
    }

    private static string ComputeSha256(string path)
    {
        using var stream = File.OpenRead(path);
        return Convert.ToHexString(SHA256.HashData(stream)).ToLowerInvariant();
    }

    private FileSystemWatcher EnsureWatcher(FileSystemWatcher? current, string folder)
    {
        if (current is not null && current.Path == folder) return current;
        current?.Dispose();

        var w = new FileSystemWatcher(folder) { IncludeSubdirectories = true, EnableRaisingEvents = true };
        void Wake(object _, FileSystemEventArgs __) { try { _wake.Release(); } catch { } }
        w.Created += Wake;
        w.Renamed += (s, e) => Wake(s, e);
        return w;
    }

    private async Task WaitAsync(TimeSpan timeout, CancellationToken ct)
    {
        try { await _wake.WaitAsync(timeout, ct); }
        catch (OperationCanceledException) { }
    }
}
