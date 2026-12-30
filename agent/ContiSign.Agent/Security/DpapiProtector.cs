using System.Runtime.Versioning;
using System.Security.Cryptography;
using System.Text;

namespace ContiSign.Agent.Security;

/// <summary>
/// Thin wrapper over Windows DPAPI (ProtectedData). Encryption is scoped to the
/// local machine with app entropy, so the service decrypts regardless of which
/// account it runs under. As the spec notes, this protects credentials against
/// unauthorized access and accidental exposure — it is NOT expected to stop a
/// local administrator who owns the machine.
/// </summary>
[SupportedOSPlatform("windows")]
public sealed class DpapiProtector
{
    private static readonly byte[] Entropy = Encoding.UTF8.GetBytes("ContiSign.Agent.v1");

    public byte[] Protect(string plaintext)
        => ProtectedData.Protect(Encoding.UTF8.GetBytes(plaintext), Entropy, DataProtectionScope.LocalMachine);

    public string Unprotect(byte[] ciphertext)
        => Encoding.UTF8.GetString(ProtectedData.Unprotect(ciphertext, Entropy, DataProtectionScope.LocalMachine));
}
