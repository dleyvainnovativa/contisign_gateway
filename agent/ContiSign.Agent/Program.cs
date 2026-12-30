using ContiSign.Agent.Api;
using ContiSign.Agent.Configuration;
using ContiSign.Agent.Data;
using ContiSign.Agent.Security;
using ContiSign.Agent.Services;
using Serilog;

var builder = Host.CreateApplicationBuilder(args);

// Run as a Windows Service (survives logout; auto-restart configured by the installer).
builder.Services.AddWindowsService(o => o.ServiceName = "ContiSign.Agent");

builder.Services.Configure<AgentOptions>(builder.Configuration.GetSection("Agent"));

// Structured local logging with daily rolling files + size cap (rotation).
var dataDir = builder.Configuration.GetSection("Agent")["DataDirectory"]
              ?? @"C:\ProgramData\ContiSign\Agent";
Directory.CreateDirectory(Path.Combine(dataDir, "logs"));
Log.Logger = new LoggerConfiguration()
    .MinimumLevel.Information()
    .WriteTo.File(
        Path.Combine(dataDir, "logs", "agent-.log"),
        rollingInterval: RollingInterval.Day,
        fileSizeLimitBytes: 10 * 1024 * 1024,
        rollOnFileSizeLimit: true,
        retainedFileCountLimit: 14)
    .CreateLogger();
builder.Logging.ClearProviders();
builder.Logging.AddSerilog(Log.Logger);

// Core singletons.
builder.Services.AddSingleton<DpapiProtector>();
builder.Services.AddSingleton<CredentialStore>();
builder.Services.AddSingleton<LocalDatabase>();
builder.Services.AddSingleton<DocumentRepository>();
builder.Services.AddSingleton<FileMover>();
builder.Services.AddSingleton<AgentState>();
builder.Services.AddSingleton<ConfigService>();
builder.Services.AddSingleton<EnrollmentService>();

// Gateway API client (owns a pooled HttpClient; token attached per request).
builder.Services.AddSingleton<GatewayClient>();

// Bootstrap runs first: enroll if needed, load config, reconcile crash state.
builder.Services.AddHostedService<BootstrapService>();
// Worker loops.
builder.Services.AddHostedService<FolderScanner>();
builder.Services.AddHostedService<SubmissionService>();
builder.Services.AddHostedService<StatusSyncService>();
builder.Services.AddHostedService<HeartbeatService>();

try
{
    await builder.Build().RunAsync();
}
finally
{
    Log.CloseAndFlush();
}
