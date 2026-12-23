## Upload a public PDF

In **Site Admin → Site Agent**, enable `media_upload` and `media_info` under **MCP commands**. Under **Media settings**, allow the **documents** area and **pdf**. The account also needs **Use FileManager Advanced**.

> Upload the attached public brochure as guide.pdf in documents. Stop if that name exists. Give me the stored URL and file size. Don't change a page.

The assistant must be able to send the file bytes. The tool takes `area`, `path` and `data_base64`. Verify the returned URL before linking it. For a page edit, follow [[Core]].

| Area | Available extensions |
| --- | --- |
| `images` | jpg, jpeg, png, webp, gif, avif |
| `documents` | pdf, docx, xlsx, pptx, txt |
| `imports` | csv, json, xml, txt |

Only JPEG, PNG and WebP in images are initially allowed. The configured folders and extensions apply to both reads and writes. Treat every uploaded file as public. A direct link can bypass the membership check on a page. Uploading an import file alone does not import any records.

### Files and limits

- Use paths relative to the selected area. Create a missing subfolder with `media_mkdir`. Start names with a letter or digit and use simple names such as `blog/open-day.webp`.
- Uploads never overwrite. SiteAgent re-encodes images. The CMS and SiteAgent size settings both apply, with a ceiling of 2 MiB. The older `media_upload_image` accepts JPEG or PNG up to 45 KiB.
- Browse with `media_list`. Read a file with `media_download`, following `next_offset` until null and supplying the original SHA-256 as `expected` for later chunks.
- Before `media_move` or `media_delete`, check links, read the current SHA-256 with `media_info` and get approval. Both require `expected` and explicit confirmation. Moving a file leaves existing links unchanged. Deletion is permanent.
