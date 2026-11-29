"""Loopback-only production transport tests; requires Python 3 and PHP with cURL."""
import argparse
import datetime
import ssl
import tempfile
import http.server
import pathlib
import subprocess
import threading

class Handler(http.server.BaseHTTPRequestHandler):
	protocol_version = "HTTP/1.1"
	def log_message(self, *args):
		pass
	def do_GET(self):
		if self.headers.get("Host") != f"media.fixture.test:{self.server.server_port}":
			self.send_error(400)
			return
		redirects = {"/redirect": "/exact", "/loop": "/loop", "/changed-dns": "/exact",
			"/blocked-redirect": "http://127.0.0.1/unused"}
		if self.path in redirects:
			self.send_response(302)
			self.send_header("Location", redirects[self.path])
			self.send_header("Content-Length", "0")
			self.end_headers()
			return
		self.send_response(200)
		self.send_header("Connection", "close")
		if self.path == "/chunked":
			self.send_header("Transfer-Encoding", "chunked")
			payload = b"9\r\n123456789\r\n0\r\n\r\n"
		else:
			payload = b"123456789" if self.path == "/large" else b"12345678"
			self.send_header("Content-Length", "16" if self.path == "/truncated" else str(len(payload)))
		self.end_headers()
		try:
			self.wfile.write(payload)
		except (BrokenPipeError, ConnectionResetError, ConnectionAbortedError):
			pass
		self.close_connection = True

def tls_fixture(directory):
	"""Create a short-lived local CA and server certificate for the optional TLS run."""
	from cryptography import x509
	from cryptography.hazmat.primitives import hashes, serialization
	from cryptography.hazmat.primitives.asymmetric import rsa
	from cryptography.x509.oid import NameOID

	now = datetime.datetime.now(datetime.timezone.utc)
	ca_key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
	server_key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
	ca_name = x509.Name([x509.NameAttribute(NameOID.COMMON_NAME, "FlatPress regression CA")])
	server_name = x509.Name([x509.NameAttribute(NameOID.COMMON_NAME, "media.fixture.test")])
	base = x509.CertificateBuilder().issuer_name(ca_name).not_valid_before(
		now - datetime.timedelta(minutes=1)).not_valid_after(now + datetime.timedelta(days=1))
	ca = base.subject_name(ca_name).public_key(ca_key.public_key()).serial_number(1).add_extension(
		x509.BasicConstraints(ca=True, path_length=0), critical=True).sign(ca_key, hashes.SHA256())
	leaf = base.subject_name(server_name).public_key(server_key.public_key()).serial_number(2).add_extension(
		x509.SubjectAlternativeName([x509.DNSName("media.fixture.test")]), critical=False).sign(ca_key, hashes.SHA256())
	cafile, certfile, keyfile = (directory / name for name in ("ca.pem", "server.pem", "key.pem"))
	cafile.write_bytes(ca.public_bytes(serialization.Encoding.PEM))
	certfile.write_bytes(leaf.public_bytes(serialization.Encoding.PEM))
	keyfile.write_bytes(server_key.private_bytes(serialization.Encoding.PEM,
		serialization.PrivateFormat.PKCS8, serialization.NoEncryption()))
	context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
	context.load_cert_chain(certfile, keyfile)
	context.sni_callback = lambda sock, host, ctx: None if host in (
		"media.fixture.test", "mismatch.fixture.test") else ssl.ALERT_DESCRIPTION_UNRECOGNIZED_NAME
	return context, cafile

def main():
	parser = argparse.ArgumentParser()
	parser.add_argument("--php", required=True)
	parser.add_argument("--extension-dir", required=True)
	parser.add_argument("--tls", action="store_true", help="Test HTTPS, SNI and certificate names (requires cryptography)")
	args = parser.parse_args()
	root = pathlib.Path(__file__).resolve().parents[3]
	with tempfile.TemporaryDirectory() as tmp, http.server.ThreadingHTTPServer(("127.0.0.1", 0), Handler) as server:
		php = [args.php, "-n", "-d", "extension_dir=" + args.extension_dir, "-d", "extension=curl"]
		scheme = "http"
		if args.tls:
			context, cafile = tls_fixture(pathlib.Path(tmp))
			server.socket = context.wrap_socket(server.socket, server_side=True)
			php.extend(["-d", "extension=openssl", "-d", "curl.cainfo=" + str(cafile),
				"-d", "openssl.cafile=" + str(cafile)])
			scheme = "https"
		worker = threading.Thread(target=server.serve_forever, daemon=True)
		worker.start()
		try:
			return subprocess.call(php + [str(pathlib.Path(__file__).with_suffix('.ph_')),
				f"{scheme}://127.0.0.1:{server.server_port}"], cwd=root)
		finally:
			server.shutdown()
if __name__ == "__main__":
	raise SystemExit(main())
