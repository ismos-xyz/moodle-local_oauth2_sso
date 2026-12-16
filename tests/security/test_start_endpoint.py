"""Live HTTP security tests for local/oauth2_sso/start.php.

Run against a real Moodle with the plugin installed and an OAuth 2 issuer selected in its settings, for example
with moodle-plugin-matrix (one run per Moodle version, MOODLE_URL set for each):

    ./matrix test -- pytest ../moodle-local_oauth2_sso/tests/security -q

Every request is made as a visitor who is not signed in, so start.php always hands over to the issuer login.
"""

import os
import re
from urllib.parse import parse_qs, urlsplit

import pytest
import requests

MOODLE_URL = os.environ.get("MOODLE_URL", "http://localhost:8051").rstrip("/")
START = f"{MOODLE_URL}/local/oauth2_sso/start.php"
MOODLE = urlsplit(MOODLE_URL)
TIMEOUT = 15

# Values an attacker could put in wantsurl to send the user off-site after signing in.
MALICIOUS = [
    "https://evil.example/",
    "http://evil.example",
    "//evil.example/",
    "///evil.example/",
    "/\\evil.example/",
    "\\\\evil.example/",
    "/%5Cevil.example/",
    "/%5cevil.example/",
    "/%2Fevil.example/",
    "/%2f%2fevil.example/",
    "/../other-app/",
    "/%2e%2e/other-app/",
    "javascript:alert(document.domain)",
    "data:text/html,<script>alert(1)</script>",
    "/my/\r\nLocation: https://evil.example/",
    "/my/\nX-Injected: 1",
    "\t//evil.example/",
    f"{MOODLE.scheme}://{MOODLE.netloc}.evil.example/",
    f"{MOODLE.scheme}://{MOODLE.netloc}@evil.example/",
    f"{MOODLE.scheme}://evil.example/{MOODLE.netloc}/",
    "https:evil.example",
    "course/view.php?id=1",
]

# Values that must reach the issuer login unchanged.
ACCEPTED = [
    "/my/",
    "/course/view.php?name=BUZZ101",
    "/course/view.php?name=Buzz%20101",
    "/course/view.php?name=a%2Fb",
    "/course/view.php?id=2#section-1",
]


def start(wantsurl=None):
    """GET start.php without following redirects, as a visitor who is not signed in."""
    params = {} if wantsurl is None else {"wantsurl": wantsurl}
    return requests.get(START, params=params, allow_redirects=False, timeout=TIMEOUT)


def issuer_login(response):
    """Assert start.php redirected to this site's auth/oauth2/login.php and return its query parameters."""
    assert response.status_code in (302, 303), response.status_code
    location = urlsplit(response.headers["Location"])
    assert (location.scheme, location.netloc) == (MOODLE.scheme, MOODLE.netloc), response.headers["Location"]
    assert location.path.endswith("/auth/oauth2/login.php"), (
        "start.php did not hand over to the issuer login: is an issuer selected in the plugin settings? "
        + response.headers["Location"]
    )
    return {key: values[0] for key, values in parse_qs(location.query).items()}


@pytest.mark.parametrize("wantsurl", ACCEPTED)
def test_site_paths_are_passed_on(wantsurl):
    params = issuer_login(start(wantsurl))
    assert params["wantsurl"] == wantsurl
    assert re.fullmatch(r"\d+", params["id"])
    assert re.fullmatch(r"[A-Za-z0-9]{10}", params["sesskey"])


@pytest.mark.parametrize("wantsurl", MALICIOUS)
def test_anything_else_becomes_the_dashboard(wantsurl):
    params = issuer_login(start(wantsurl))
    assert params["wantsurl"] == "/my/"


def test_missing_wantsurl_becomes_the_dashboard():
    assert issuer_login(start())["wantsurl"] == "/my/"


@pytest.mark.parametrize("wantsurl", MALICIOUS)
def test_no_header_injection(wantsurl):
    response = start(wantsurl)
    assert "X-Injected" not in response.headers
    assert response.headers["Location"].count("://") == 1


def test_request_values_are_not_reflected():
    marker = "/my/<script>ismos-sso-probe</script>"
    response = start(marker)
    assert "ismos-sso-probe" not in response.text


def test_issuer_login_still_requires_the_session_key():
    """start.php must not open a way round require_sesskey() in auth/oauth2/login.php."""
    params = issuer_login(start("/my/"))
    response = requests.get(
        f"{MOODLE_URL}/auth/oauth2/login.php",
        params={"id": params["id"], "wantsurl": "/my/"},
        allow_redirects=False,
        timeout=TIMEOUT,
    )
    location = response.headers.get("Location", "")
    assert urlsplit(location).netloc in ("", MOODLE.netloc), f"redirected off-site without a sesskey: {location}"
    assert response.status_code != 200 or "sesskey" in response.text.lower() or "invalid" in response.text.lower()


def test_session_key_belongs_to_the_session():
    """The sesskey in the redirect only works with the session cookie start.php set, so it cannot be replayed."""
    params = issuer_login(start("/my/"))
    response = requests.get(
        f"{MOODLE_URL}/auth/oauth2/login.php",
        params={"id": params["id"], "wantsurl": "/my/", "sesskey": params["sesskey"]},
        allow_redirects=False,
        timeout=TIMEOUT,
    )
    location = response.headers.get("Location", "")
    assert urlsplit(location).netloc in ("", MOODLE.netloc), f"sesskey accepted without its session: {location}"


def test_redirect_chain_only_leaves_for_the_issuer():
    """Following the chain from start.php, the first off-site hop is the issuer's authorisation endpoint."""
    session = requests.Session()
    url = f"{START}?wantsurl=%2F%2Fevil.example%2F"
    for _ in range(5):
        response = session.get(url, allow_redirects=False, timeout=TIMEOUT)
        if response.status_code not in (301, 302, 303, 307, 308):
            pytest.fail(f"chain stopped at {url} with {response.status_code}")
        url = response.headers["Location"]
        if urlsplit(url).netloc != MOODLE.netloc:
            break
    assert "evil.example" not in urlsplit(url).netloc
    assert "/authorize" in urlsplit(url).path or "response_type=code" in url, url
