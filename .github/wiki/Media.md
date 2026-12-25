## Upload a public PDF

In **Site Admin → Site Agent**, have an administrator allow `media_upload` and `media_info` for the group. If you saved a personal list, select both in **My commands** too. In 0.6.2 use the shared **MCP commands** tab. See [[Security]].

Under **Media settings**, allow the **documents** area and **pdf**. The connected account also needs **Use FileManager Advanced**.

> Upload the attached public brochure as guide.pdf in documents. Stop if that name exists. Give me the stored URL and file size. Don't change a page.

The assistant must be able to send the file bytes. The tool takes `area`, `path` and `data_base64`. Verify the returned URL before linking it. For a page edit, follow [[Core]].

| Area | Available extensions |
| --- | --- |
| `images` | jpg, jpeg, png, webp, gif, avif |
| `documents` | pdf, docx, xlsx, pptx, txt |
| `imports` | csv, json, xml, txt |

Only JPEG, PNG and WebP in images are initially allowed. The configured folders and extensions apply to both reads and writes. Treat every uploaded file as public. A direct link can bypass the membership check on a page. Uploading an import file alone does not import any records.

### Set the upload limit

In **Media settings**, enter a number, choose **KB** or **MB**, then click **Save media settings**. For example, use **512 KB** for small images or **1.5 MB** for brochures. The limit applies across all enabled folders.

SiteAgent uses 1 MB = 1024 KB. The maximum is 2 MB. If CMSMS allows less, the lower limit applies. Check **Current limit including CMS settings** after saving. On 0.6.2 this field uses bytes. Existing limits carry over automatically, so you do not need to convert and re-enter them.

### Files and limits

- Use paths relative to the selected area. Create a missing subfolder with `media_mkdir`. Start names with a letter or digit and use simple names such as `blog/open-day.webp`.
- Uploads never overwrite. SiteAgent re-encodes images. The CMS and SiteAgent size settings both apply, with a ceiling of 2 MiB. The older `media_upload_image` accepts JPEG or PNG up to 45 KiB.
- Browse with `media_list`. Read a file with `media_download`, following `next_offset` until null and supplying the original SHA-256 as `expected` for later chunks.
- Before `media_move` or `media_delete`, check links, read the current SHA-256 with `media_info` and get approval. Both require `expected` and explicit confirmation. Moving a file leaves existing links unchanged. Deletion is permanent.
