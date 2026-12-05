using System;
using System.Diagnostics;
using System.IO;
using System.Net;
using System.Net.Sockets;
using System.Threading;
using System.Windows.Forms;

/// <summary>
/// Pulse Analytics desktop application.
///
/// Starts the private dashboard server (loopback only) if it is not running,
/// waits until it really answers, then opens it in an app-style window.
/// The server runs with PULSE_DESKTOP_APP=1 so the app keeps its own
/// long-lived session: sign in once and it reopens signed in.
/// </summary>
internal static class Program
{
    private const string AppName = "Pulse Analytics";
    private static readonly int[] Ports = new int[] { 8097, 8098, 8099, 8100 };

    [STAThread]
    private static void Main()
    {
        Application.EnableVisualStyles();

        string logFile = null;
        try
        {
            string exeDir = Path.GetDirectoryName(Application.ExecutablePath);
            string root = Path.GetFullPath(Path.Combine(exeDir, ".."));
            string logDir = Path.Combine(root, "storage", "logs");
            Directory.CreateDirectory(logDir);
            logFile = Path.Combine(logDir, "desktop-launch.log");

            Append(logFile, "--- launch requested (" + Application.ExecutablePath + ")");

            int port = FindAppPort();
            if (port == 0)
            {
                port = StartServer(root, logDir, logFile);
            }
            else
            {
                Append(logFile, "reusing running server on port " + port);
            }

            string baseUrl = "http://127.0.0.1:" + port;
            string browser = FindBrowser();
            if (browser == null)
            {
                Append(logFile, "no Edge/Chrome found; opening the default browser");
                Process.Start(new ProcessStartInfo(baseUrl) { UseShellExecute = true });
                return;
            }

            string profile = Path.Combine(
                Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
                "PulseAnalytics", "Browser");
            Directory.CreateDirectory(profile);

            string arguments = "--app=" + baseUrl + "/index.php"
                + " --user-data-dir=\"" + profile + "\""
                + " --no-first-run --no-default-browser-check --window-size=1500,950";

            Append(logFile, "opening app window: " + browser);
            Process.Start(new ProcessStartInfo(browser, arguments) { UseShellExecute = true });
            Append(logFile, "launch finished");
        }
        catch (Exception ex)
        {
            string message = "Pulse Analytics could not start.\n\n" + ex.Message;
            if (!string.IsNullOrEmpty(logFile))
            {
                message += "\n\nLog: " + logFile;
            }
            Append(logFile, "FAILED: " + ex);
            MessageBox.Show(message, AppName, MessageBoxButtons.OK, MessageBoxIcon.Error);
        }
    }

    private static int FindAppPort()
    {
        foreach (int port in Ports)
        {
            // Skip the HTTP probe for free ports so a cold start does not wait
            // on four connection timeouts.
            if (!PortBusy(port))
            {
                continue;
            }
            if (IsApp(port))
            {
                return port;
            }
        }
        return 0;
    }

    private static bool IsApp(int port)
    {
        try
        {
            HttpWebRequest request = (HttpWebRequest)WebRequest.Create("http://127.0.0.1:" + port + "/login.php");
            request.Proxy = null;
            request.Timeout = 2000;
            request.ReadWriteTimeout = 2000;
            request.UserAgent = "PulseAnalyticsLauncher";
            using (HttpWebResponse response = (HttpWebResponse)request.GetResponse())
            {
                if ((int)response.StatusCode != 200)
                {
                    return false;
                }
                using (StreamReader reader = new StreamReader(response.GetResponseStream()))
                {
                    string body = reader.ReadToEnd();
                    return body.IndexOf("Pulse", StringComparison.OrdinalIgnoreCase) >= 0;
                }
            }
        }
        catch
        {
            return false;
        }
    }

    private static bool PortBusy(int port)
    {
        try
        {
            using (TcpClient client = new TcpClient())
            {
                IAsyncResult result = client.BeginConnect("127.0.0.1", port, null, null);
                if (!result.AsyncWaitHandle.WaitOne(700))
                {
                    return false;
                }
                client.EndConnect(result);
                return true;
            }
        }
        catch
        {
            return false;
        }
    }

    private static int StartServer(string root, string logDir, string logFile)
    {
        string php = FindPhp();
        if (php == null)
        {
            throw new InvalidOperationException(
                "PHP was not found. Install XAMPP (C:\\xampp\\php\\php.exe) or add php.exe to PATH.");
        }

        int port = 0;
        foreach (int candidate in Ports)
        {
            if (!PortBusy(candidate))
            {
                port = candidate;
                break;
            }
        }
        if (port == 0)
        {
            throw new InvalidOperationException("No free port in 8097-8100. Close the program using one of them.");
        }

        string serverLog = Path.Combine(logDir, "desktop-server.log");
        string command = "/c \"\"" + php + "\" -S 127.0.0.1:" + port + " -t public >> \"" + serverLog + "\" 2>&1\"";

        ProcessStartInfo info = new ProcessStartInfo("cmd.exe", command);
        info.UseShellExecute = false;
        info.CreateNoWindow = true;
        info.WorkingDirectory = root;
        info.EnvironmentVariables["PULSE_DESKTOP_APP"] = "1";
        Process.Start(info);

        Append(logFile, "starting server with " + php + " on port " + port);

        for (int i = 0; i < 80; i++)
        {
            Thread.Sleep(250);
            if (IsApp(port))
            {
                Append(logFile, "server ready on port " + port);
                return port;
            }
        }

        throw new InvalidOperationException(
            "The dashboard server did not start on port " + port + ". See " + serverLog);
    }

    private static string FindPhp()
    {
        string[] candidates = new string[] { @"C:\xampp\php\php.exe", @"C:\php\php.exe" };
        foreach (string candidate in candidates)
        {
            if (File.Exists(candidate))
            {
                return candidate;
            }
        }

        string path = Environment.GetEnvironmentVariable("PATH");
        if (!string.IsNullOrEmpty(path))
        {
            foreach (string entry in path.Split(';'))
            {
                string dir = entry.Trim();
                if (dir.Length == 0)
                {
                    continue;
                }
                try
                {
                    string candidate = Path.Combine(dir, "php.exe");
                    if (File.Exists(candidate))
                    {
                        return candidate;
                    }
                }
                catch
                {
                }
            }
        }
        return null;
    }

    private static string FindBrowser()
    {
        string programFiles = Environment.GetFolderPath(Environment.SpecialFolder.ProgramFiles);
        string programFilesX86 = Environment.GetFolderPath(Environment.SpecialFolder.ProgramFilesX86);
        string[] candidates = new string[]
        {
            Path.Combine(programFiles, @"Microsoft\Edge\Application\msedge.exe"),
            Path.Combine(programFilesX86, @"Microsoft\Edge\Application\msedge.exe"),
            Path.Combine(programFiles, @"Google\Chrome\Application\chrome.exe"),
            Path.Combine(programFilesX86, @"Google\Chrome\Application\chrome.exe")
        };
        foreach (string candidate in candidates)
        {
            if (File.Exists(candidate))
            {
                return candidate;
            }
        }
        return null;
    }

    private static void Append(string logFile, string message)
    {
        if (string.IsNullOrEmpty(logFile))
        {
            return;
        }
        try
        {
            File.AppendAllText(logFile,
                DateTime.Now.ToString("yyyy-MM-dd HH:mm:ss") + " " + message + Environment.NewLine);
        }
        catch
        {
        }
    }
}
