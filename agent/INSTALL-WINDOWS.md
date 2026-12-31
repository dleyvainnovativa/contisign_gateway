# Installing the ContiSign Agent as a Windows Service

The agent is a .NET 10 Worker Service that watches reception folders on a client
machine and submits PDFs to the central Gateway server over HTTPS. It is
published **self-contained** (`win-x64`, single file), so **the client machine
needs no .NET runtime installed** — only Windows.

There are two ways to install it:

- **A. PowerShell script** (`install/install-service.ps1`) — fastest, no extra
  tooling. Recommended for most sites.
- **B. MSI installer** (`install/ContiSign.Agent.wxs`, built with WiX) — for
  fleet deployment via GPO / Intune / SCCM.

---

## 0. Before you start

You need:

1. **A build machine with the .NET 10 SDK** (to produce the published binaries).
   This can be your dev box — it does **not** have to be the client machine.
   Download: <https://dotnet.microsoft.com/download/dotnet/10.0>.
2. **An enrollment code** for this agent. In the admin panel go to
   **Agentes → Nuevo agente**, create the agent, and copy the one-time
   enrollment code (it is short-lived — `GATEWAY_ENROLL_TTL` minutes, default 15).
3. **The Gateway server URL**, e.g. `https://gateway.example.com`.
4. **Administrator rights** on the client machine (installing a service and
   setting failure-recovery requires elevation).

---

## 1. Publish the binaries (on the build machine)

From the repository root:

```powershell
cd agent\install
dotnet publish ..\ContiSign.Agent\ContiSign.Agent.csproj -c Release -o .\publish
```

This writes a self-contained build to `agent\install\publish\`
(`ContiSign.Agent.exe` + `appsettings.json` + runtime). Copy the whole
`install\` folder (which now contains `publish\` and `install-service.ps1`) to
the client machine, e.g. to `C:\Temp\contisign-agent\`.

---

## 2A. Install with the PowerShell script (recommended)

On the **client machine**, open **PowerShell as Administrator** and run:

```powershell
cd C:\Temp\contisign-agent
# If scripts are blocked, allow for this process only:
Set-ExecutionPolicy -Scope Process -ExecutionPolicy Bypass

.\install-service.ps1 `
    -ServerUrl "https://gateway.example.com" `
    -EnrollmentCode "ABC123-XYZ789"
```

The script:

- copies the published files to `C:\Program Files\ContiSign\Agent`,
- writes `ServerUrl` + `EnrollmentCode` into `appsettings.json`,
- creates the service **ContiSign.Agent** (auto-start, LocalSystem),
- sets auto-restart on failure (restart after 5 s, three times, reset daily),
- starts the service.

Optional parameters: `-InstallDir`, `-PublishDir`, `-ServiceName`.

On first start the agent enrolls with the server (exchanging the enrollment
code for a permanent Sanctum token, stored encrypted with **DPAPI** under the
service account), then begins watching the folders defined in its remote config.

---

## 2B. Install with the MSI (fleet deployment)

On the build machine, with the [WiX Toolset](https://wixtoolset.org/) installed:

```powershell
cd agent\install
dotnet publish ..\ContiSign.Agent\ContiSign.Agent.csproj -c Release -o .\publish
wix build ContiSign.Agent.wxs -o ContiSign.Agent.msi
```

Install silently, passing the server URL and enrollment code as properties:

```powershell
msiexec /i ContiSign.Agent.msi /qn `
    SERVERURL="https://gateway.example.com" `
    ENROLLMENTCODE="ABC123-XYZ789"
```

Because each agent needs its **own** enrollment code, generate one per machine
(or use the admin panel's bulk-enrollment flow) and pass it in the MSI
transform / deployment variable.

---

## 3. Verify

```powershell
Get-Service ContiSign.Agent
# Status should be "Running".

# Live log:
Get-Content "C:\ProgramData\ContiSign\Agent\logs\*.log" -Tail 40 -Wait
```

In the admin panel, **Agentes** should show this agent as **online** within one
heartbeat interval (~30 s), with its last-seen timestamp advancing.

---

## 4. Watched folders and the service account  ⚠️ important

Reception folders are defined in the agent's **remote configuration** (served by
the Gateway), not in `appsettings.json`. After enrollment, set them in the admin
panel for this agent.

The service runs as **LocalSystem** by default. LocalSystem can watch **local
paths** (`D:\Recepcion\...`) fine, but it **cannot see mapped network drives**
(`Z:\`) and has no network identity. If the agent must watch a **network share**:

1. Use a **UNC path** (`\\fileserver\recepcion\clienteA`), never a mapped drive
   letter.
2. Run the service as a **domain account** that has read/write/delete on that
   share. Change it after install:

   ```powershell
   sc.exe config ContiSign.Agent obj= "DOMINIO\svc-contisign" password= "********"
   Restart-Service ContiSign.Agent
   ```

   Grant that account **"Log on as a service"** (Local Security Policy →
   Local Policies → User Rights Assignment).

The agent needs permission to **move** processed files out of the reception
folder (into its processed/error subfolders), so write + delete on the share are
required, not just read.

---

## 5. Update to a new version

```powershell
# On the client, from the folder holding the new publish\ output:
Stop-Service ContiSign.Agent
Copy-Item .\publish\* "C:\Program Files\ContiSign\Agent" -Recurse -Force
Start-Service ContiSign.Agent
```

The agent keeps its enrollment token, local SQLite state and logs under
`C:\ProgramData\ContiSign\Agent`, so an in-place binary update does **not**
re-enroll or lose tracking state. (Re-running `install-service.ps1` also works —
it recreates the service and re-injects the settings.)

---

## 6. Uninstall

```powershell
Stop-Service ContiSign.Agent -Force
sc.exe delete ContiSign.Agent
Remove-Item "C:\Program Files\ContiSign\Agent" -Recurse -Force
# Optional — removes local state, logs and the encrypted token:
Remove-Item "C:\ProgramData\ContiSign\Agent" -Recurse -Force
```

For the MSI: `msiexec /x ContiSign.Agent.msi /qn`.

In the admin panel, revoke or delete the agent under **Agentes** so its token
can no longer be used.

---

## Troubleshooting

| Symptom | Likely cause / fix |
|---|---|
| Service won't start (error 1053) | Wrong binary or missing publish output. Re-publish self-contained (`win-x64`), confirm `ContiSign.Agent.exe` exists in the install dir. |
| Stays **offline** in the panel | `ServerUrl` wrong/unreachable, TLS cert not trusted, or firewall blocks outbound 443. Check the log for the enrollment/heartbeat error. |
| "Enrollment failed / code expired" | The code is one-time and short-lived. Generate a fresh one in **Agentes** and re-run the installer. |
| Files not picked up | Folder not in remote config, path is a mapped drive under LocalSystem (use UNC + a domain service account), or files still being written (`FileStableSeconds`). |
| Can't move/delete processed files | Service account lacks write/delete on the share (see §4). |
| Logs | `C:\ProgramData\ContiSign\Agent\logs\` — raise detail with `"Serilog": { "MinimumLevel": "Debug" }` in `appsettings.json`, then restart. |

See `agent/README.md` for the agent's architecture and `../DEPLOYMENT.md` for the
server side.
