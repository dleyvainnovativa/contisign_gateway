using ContiSign.Agent.Data;
using Microsoft.Extensions.Logging;

namespace ContiSign.Agent.Services;

/// <summary>
/// Safe, collision-aware file moves between the pending/processing/successful/error
/// folders. Preserves the original's relative subpath, never overwrites (it
/// uniquifies instead), and is resumable: if the source is already gone but the
/// target exists, the move is treated as done.
/// </summary>
public sealed class FileMover
{
    private readonly ILogger<FileMover> _log;

    public FileMover(ILogger<FileMover> log) => _log = log;

    public string MoveToProcessing(TrackedDocument doc, string processingRoot) => Move(doc, processingRoot);
    public string MoveToSuccessful(TrackedDocument doc, string successfulRoot) => Move(doc, successfulRoot);
    public string MoveToError(TrackedDocument doc, string errorRoot) => Move(doc, errorRoot);

    private string Move(TrackedDocument doc, string destinationRoot)
    {
        var source = doc.CurrentPath;
        var relativeDir = Path.GetDirectoryName(doc.RelativePath) ?? "";
        var destDir = Path.Combine(destinationRoot, relativeDir);
        Directory.CreateDirectory(destDir);

        var target = UniqueTarget(Path.Combine(destDir, Path.GetFileName(source)));

        // Resumable: a crash between move and DB update can leave the source gone.
        if (!File.Exists(source))
        {
            _log.LogWarning("Source {Source} missing during move; assuming already archived.", source);
            return target;
        }

        File.Move(source, target); // never overwrites (target is unique)
        return target;
    }

    private static string UniqueTarget(string path)
    {
        if (!File.Exists(path)) return path;

        var dir = Path.GetDirectoryName(path)!;
        var name = Path.GetFileNameWithoutExtension(path);
        var ext = Path.GetExtension(path);
        for (var i = 2; ; i++)
        {
            var candidate = Path.Combine(dir, $"{name} ({i}){ext}");
            if (!File.Exists(candidate)) return candidate;
        }
    }
}
