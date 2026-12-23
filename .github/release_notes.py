"""Render the notes for a SiteAgent tag, e.g. python3 .github/release_notes.py v0.6.1."""
import html
import re
import sys
from pathlib import Path


def release_notes(tag):
    if not re.fullmatch(r"v\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?", tag):
        raise SystemExit(f"Invalid SiteAgent version tag: {tag}")

    version = tag[1:]
    changelog = Path("docs/changelog.inc").read_text(encoding="utf-8")
    headings = re.split(r"<h4>Version ([^<]+)</h4>", changelog)
    sections = [body for number, body in zip(headings[1::2], headings[2::2]) if number == version]
    items = re.findall(r"<li>(.*?)</li>", sections[0], re.DOTALL) if len(sections) == 1 else []
    if not any(html.unescape(re.sub(r"<[^>]*>", "", item)).strip() for item in items):
        raise SystemExit(f"Expected one changelog section with a list of changes for {tag}")

    # A reviewed implementation list can add release-specific instructions and links.
    reviewed = Path(".github/release-notes") / f"{tag}.md"
    if reviewed.is_file():
        notes = reviewed.read_text(encoding="utf-8").strip()
        if not re.search(r"^(?:[-*]|\d+\.)\s+\S", notes, re.MULTILINE):
            raise SystemExit(f"Missing implementation list in {reviewed}")
        return notes

    # Render the same list and paragraphs shown by the module's GetChangeLog().
    body = re.sub(r"</?ul>", "", sections[0])
    body = re.sub(r"(?m)^[ \t]*<li>", "- ", body).replace("</li>", "")
    body = body.replace("<p>", "\n").replace("</p>", "\n")
    body = re.sub(r"</?strong>", "**", body)
    body = re.sub(r"\n{3,}", "\n\n", body.strip())
    return f"## SiteAgent {version}\n\n{html.unescape(body)}"


if __name__ == "__main__":
    print(release_notes(sys.argv[1]))
