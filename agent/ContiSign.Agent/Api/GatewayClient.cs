using System.Net;
using System.Net.Http.Json;
using ContiSign.Agent.Configuration;
using ContiSign.Agent.Data;
using ContiSign.Agent.Security;
using Microsoft.Extensions.Options;

namespace ContiSign.Agent.Api;

/// <summary>
/// HTTP client for the Gateway agent API. The bearer token is attached per
/// request from the DPAPI-protected credential store; it is never logged.
/// Upload/status calls classify transport + HTTP failures so callers can retry
/// safely (reception is idempotent on the document uuid).
/// </summary>
public sealed class GatewayClient
{
    private readonly HttpClient _http;
    private readonly CredentialStore _creds;

    public GatewayClient(CredentialStore creds, IOptions<AgentOptions> options)
    {
        _creds = creds;

        // PooledConnectionLifetime lets a long-running service pick up DNS changes.
        var handler = new SocketsHttpHandler { PooledConnectionLifetime = TimeSpan.FromMinutes(5) };
        _http = new HttpClient(handler) { Timeout = TimeSpan.FromSeconds(120) };

        var baseUrl = creds.Current?.ServerUrl ?? options.Value.ServerUrl;
        if (!string.IsNullOrWhiteSpace(baseUrl))
            _http.BaseAddress = new Uri(baseUrl.TrimEnd('/') + "/");
    }

    public async Task<EnrollResponse?> EnrollAsync(string code, string name, string hostname, string version, CancellationToken ct)
    {
        using var form = new MultipartFormDataContent
        {
            { new StringContent(code), "code" },
            { new StringContent(name), "name" },
            { new StringContent(hostname), "hostname" },
            { new StringContent(version), "app_version" },
        };
        using var resp = await _http.PostAsync("api/v1/agent/enroll", form, ct);
        if (!resp.IsSuccessStatusCode) return null;
        return await resp.Content.ReadFromJsonAsync<EnrollResponse>(cancellationToken: ct);
    }

    public async Task<RemoteConfig?> GetConfigurationAsync(CancellationToken ct)
    {
        using var req = Authed(HttpMethod.Get, "api/v1/agent/configuration");
        using var resp = await _http.SendAsync(req, ct);
        if (!resp.IsSuccessStatusCode) return null;
        return await resp.Content.ReadFromJsonAsync<RemoteConfig>(cancellationToken: ct);
    }

    public async Task<HeartbeatResponse?> HeartbeatAsync(HeartbeatRequest body, CancellationToken ct)
    {
        using var req = Authed(HttpMethod.Post, "api/v1/agent/heartbeat");
        req.Content = JsonContent.Create(body);
        using var resp = await _http.SendAsync(req, ct);
        if (!resp.IsSuccessStatusCode) return null;
        return await resp.Content.ReadFromJsonAsync<HeartbeatResponse>(cancellationToken: ct);
    }

    public enum UploadOutcome { Accepted, Retryable, Rejected }

    /// <summary>Upload one document. 2xx = accepted, 5xx/timeout = retryable, 4xx = rejected.</summary>
    public async Task<(UploadOutcome outcome, DocumentStoreResponse? resp)> UploadAsync(TrackedDocument doc, CancellationToken ct)
    {
        try
        {
            await using var stream = File.OpenRead(doc.CurrentPath);
            using var content = new MultipartFormDataContent
            {
                { new StringContent(doc.Uuid), "uuid" },
                { new StringContent(doc.OriginalFilename), "original_filename" },
                { new StringContent(doc.Extension), "extension" },
            };
            if (!string.IsNullOrEmpty(doc.Sha256))
                content.Add(new StringContent(doc.Sha256), "sha256");
            if (!string.IsNullOrEmpty(doc.RelativePath))
                content.Add(new StringContent(doc.RelativePath), "relative_path");

            var file = new StreamContent(stream);
            file.Headers.ContentType = new System.Net.Http.Headers.MediaTypeHeaderValue("application/pdf");
            content.Add(file, "file", doc.OriginalFilename);

            using var req = Authed(HttpMethod.Post, "api/v1/documents");
            req.Content = content;
            using var resp = await _http.SendAsync(req, ct);

            if (resp.IsSuccessStatusCode)
            {
                var payload = await resp.Content.ReadFromJsonAsync<DocumentStoreResponse>(cancellationToken: ct);
                return (UploadOutcome.Accepted, payload);
            }
            // 503 reception paused / 507 storage full / 5xx → retry later.
            if ((int)resp.StatusCode >= 500 || resp.StatusCode == HttpStatusCode.ServiceUnavailable)
                return (UploadOutcome.Retryable, null);
            return (UploadOutcome.Rejected, null);
        }
        catch (Exception) // network/timeout/IO → retry; server idempotency makes this safe.
        {
            return (UploadOutcome.Retryable, null);
        }
    }

    public async Task<StatusResponse?> StatusAsync(IEnumerable<string> uuids, CancellationToken ct)
    {
        using var req = Authed(HttpMethod.Post, "api/v1/documents/status");
        req.Content = JsonContent.Create(new { uuids });
        using var resp = await _http.SendAsync(req, ct);
        if (!resp.IsSuccessStatusCode) return null;
        return await resp.Content.ReadFromJsonAsync<StatusResponse>(cancellationToken: ct);
    }

    public async Task AcknowledgeAsync(IEnumerable<Acknowledgement> acks, CancellationToken ct)
    {
        using var req = Authed(HttpMethod.Post, "api/v1/documents/acknowledge");
        req.Content = JsonContent.Create(new { acknowledgements = acks });
        using var resp = await _http.SendAsync(req, ct);
        resp.EnsureSuccessStatusCode();
    }

    private HttpRequestMessage Authed(HttpMethod method, string uri)
    {
        var req = new HttpRequestMessage(method, uri);
        var token = _creds.Token;
        if (!string.IsNullOrEmpty(token))
            req.Headers.Authorization = new System.Net.Http.Headers.AuthenticationHeaderValue("Bearer", token);
        return req;
    }
}
