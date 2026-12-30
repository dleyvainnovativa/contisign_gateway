# ContiSign Agent — Windows Service (.NET 10)

The client-side agent: watches local folders for PDFs, pushes them to the
Gateway server, tracks each one locally, and moves the file to a
successful/error folder once ContiSign has confirmed. It never talks to
ContiSign directly — only to the central server.

## Build & publish

```powershell
dotnet publish .\ContiSign.Agent\ContiSign.Agent.csproj -c Release -o .\install\publish
```

This produces a self-contained single-file exe (no .NET needed on the client).

## Install (as a Windows Service)

Generate an enrollment code in the admin panel (Clientes → *Inscribir agente*),
then, from an elevated PowerShell:

```powershell
cd install
.\install-service.ps1 -ServerUrl "https://gateway.example.com" -EnrollmentCode "ABC123-XYZ789"
```

The script copies files, writes the server URL + code into `appsettings.json`,
registers the `ContiSign.Agent` service (LocalSystem, auto-start) with
**auto-restart recovery**, and starts it. A WiX MSI definition
(`install/ContiSign.Agent.wxs`) is included as an alternative packaging route.

## How it works

Four background loops run under the Windows Service host; a bootstrap step runs
first (enroll if needed, crash recovery, config refresh):

| Loop | Does |
| --- | --- |
| **FolderScanner** | Periodic incremental scan **+** FileSystemWatcher (never watcher-only). Takes a file only when it's complete (stable mtime + not locked), assigns a UUID, computes SHA-256, records it in SQLite as `Detected`. |
| **SubmissionService** | Uploads `Detected` docs to `POST /documents` with a concurrency cap; moves accepted files to the processing folder. Reception is idempotent on the UUID, so retries never double-register. |
| **StatusSyncService** | Polls `POST /documents/status` in bounded batches; on `successful` moves the file to the successful folder, on `failed`/`requires_review`/`cancelled` to the error folder, then acknowledges archival. |
| **HeartbeatService** | Reports counts/disk/version; applies the control response (enabled, pause, reception, and a config refresh when the version changed). |

### Local state machine (SQLite)

```
Detected → Submitting → Submitted → AwaitingResult → Archived
                               └──────────────→ ArchiveFailed (move failed)
```

### Safety & recovery

- **Credentials** (server URL, agent UUID, token) are stored **DPAPI-encrypted**
  under the service account; plaintext never hits disk or logs.
- **Config** is cached encrypted locally, so the agent keeps working with its
  last-known settings if the server is briefly unreachable.
- **Crash recovery**: on start, any document left `Submitting` returns to
  `Detected` (re-upload is idempotent). Pending work lives in SQLite, so a
  restart loses nothing.
- **File moves** preserve the original, never overwrite (they uniquify), mirror
  the source subfolder structure, and are resumable.
- **Logging**: Serilog daily rolling files with a 10 MB size cap and 14-day
  retention at `C:\ProgramData\ContiSign\Agent\logs`. No credentials or document
  contents are logged.

## Configuration (`appsettings.json`)

Only bootstrap values live here; everything operational (folders, intervals,
limits) is managed centrally and pulled from the server:

```json
{
  "Agent": {
    "ServerUrl": "https://gateway.example.com",
    "EnrollmentCode": "ABC123-XYZ789",
    "Name": "Recepción",
    "DataDirectory": "C:\\ProgramData\\ContiSign\\Agent",
    "FileStableSeconds": 5,
    "StatusBatchSize": 200
  }
}
```

The agent's folders (pending / processing / successful / error) and its scan,
status and heartbeat intervals are set per agent in the admin panel and arrive
via the configuration endpoint.
