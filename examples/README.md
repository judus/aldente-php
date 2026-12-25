# Agent workflows in Studio

Import the JSON files in this folder into a Laravel Studio with these nodes enabled. The workbench registers all three groups. No source code or service credentials travel inside these workflows.

## Try a workflow

1. Start the [workbench](../workbench/README.md). Import [Repeat Until](repeat-until.json). Turn on **Trace execution**, then queue with the default limit. It appends a letter until the answer is `aaa`. Use **Inspect run** on Repeat Until to see both passes. No provider needed.
2. Set `OPENAI_API_KEY` in the host environment and choose a model that supports the features you use. Refresh cached configuration and restart existing workers after settings change. Import [Composition Tool](agent-tool.json) to try a single permitted tool. The model can request uppercase text from the embedded Normalize composition.
3. Import [CV Studio](cv-studio.json). Click **Queue**. Leave **fromUrl** off for the fictional job text, or enable it and supply a direct HTTPS link as **vacancy**. **masterYaml** supplies the source and **pageLimit** sets the A4 maximum. The default target is one page.
4. Review the PDF and the separate recommendations at the pause. **Continue** runs Save PDF. **Cancel** stops before the save. The PDF workflow sidecar is disabled. Inspect the workflow before giving it real data or running it remotely.

The agent examples make billed calls when queued. The CV sends job text, a source catalogue and PDF proofs including contact information to the configured provider. Only use data you have permission to share. Pasted data lives in the workflow and its exports. For a private master, connect **Read Text File** to **YAML Decode** in place of the Text node and remove the embedded master and parameter.

## What the CV agents may change

The job analyst extracts criteria. The editor chooses references from the catalogue. The embedded **Layout review** composition renders an A4 proof with Dompdf, measures its page count and sends the proof to a reviewer. A rejection or a page count outside the requested range asks the editor for a new selection. Attempts stop at approval, repetition, the workflow's pass limit or a budget error. Approval releases the exact reviewed bytes. Human review remains necessary for line breaks, clipping and relevance.

The source accepts a schema 6 CV with `document_type: CV`, `person.name`, `person.title`, `person.contact.email`, a nonempty list of `experience_and_focus` strings and both `projects.personal` and `projects.professional` lists. Each project has a name and description. Add `variants` to a project for alternate exact descriptions and `profile_variants` at the root for alternate lists of sentences. Employment entries include role, employer, from, optional to and a nonempty list of responsibilities. Quote dates in YAML.

**CV · Source library** accepts a JSON list in **Profile sections** directly or over a cable from Text. Use a blank value for all available sections. For example, the following list selects six sections in this order.

```json
["intro text", "tech-stack", "Agentic Development", "Education", "Languages", "About me"]
```

These correspond to `experience_and_focus`, `technical_stack`, `agentic_systems`, `education`, `languages` and `about_me`. The list must be nonempty, use the exact names and contain only available sections, once each. The output edition records `profile_sections` and omits excluded content. The source stays intact.

**CV · Select references** accepts a page range. Set both ends to the same number for a fixed page count. **Keep every project** lets the agent rank entries and choose supplied variants. Unranked projects follow in their source order. **Keep full employment history** retains every job in source order. **Lock 10 pt** also fixes margins at 43 pt. Otherwise the agent can select 10–12 pt type and 32–60 pt margins. The optional design reference path is relative to `aldente.document_root`. Each review sends both that PDF and the candidate to the provider. The reference is visual guidance only. Suggestions remain in the report.

**CV · Reviewed edition** supplies the approved PDF, report, JSON document for YAML Encode, PHP ArrayObject edition and ongoing conversation. To review a custom design, replace **Render proof** inside the loop with **Prepare edition → your renderer → Measure proof**. Connect Prepare's state directly to Measure's draft. Pass the edition, font and margin to the renderer, then its PDF to Measure. Respect `profile_sections` and the source text in your renderer. Measure requires Poppler’s `pdfinfo`. Connect its copy to **Review and revise** so preview and save receive the very same bytes.

## Register in a Laravel host

Use the same explicit registry as the [workbench provider](../workbench/app/StudioServiceProvider.php). Add the desired classes from `Maduser\Aldente\Laravel\Ai\WorkflowNodes::AGENTS`, `DOCUMENTS` and `CV` to `aldente.nodes`. The CV example uses all three groups and the standard nodes. Restrict the host to trusted operators.

- Each `aldente.ai_services` profile has a label, OpenAI model and server-only key. Optionally set `embedding_model`. Embeddings uses a separate request with the chosen dimensions. It returns an index and token count. Semantic Search ranks passages by cosine similarity and returns their original positions and exact text.
- Set both `input_micros` and `output_micros` in a profile to enable cost estimates. Use integer micro-USD per thousand tokens. The conversation cost control uses total micro-USD, with zero disabling the cost cutoff. Missing rates produce unknown costs. Estimates use the two rates without provider discounts or fees.
- A Conversation creates fresh run-local history and a shared budget. Chain **Conversation → AI Agent → AI Agent** using the conversation output. Branches inherit the same transcript up to the fork and share spending limits. The SDK sends previous messages with each turn. Tools and binary attachments apply to the next turn only. A new run starts empty. No provider-side conversation ID is required.
- The SDK checks cancellation and budgets at generation boundaries. A response can cross a threshold before its usage becomes known. Excess usage stops the workflow before another step. This is not a prepaid cap. The independent single-shot AI Request and Embeddings nodes are outside that conversation budget.
- Use **Prompt Template** with JSON pointers such as `{{/projects/0/name}}`. Use **Structured Output** or the agent's response field with a JSON object such as `{"answer":"string","ids":"string[]","done":"bool"}`. Fields are required. Supported types are string, int, float, bool, string[] and int[]. An empty object requests plain text. The SDK receives the field schema and the host validates returned data again.
- **Composition Tool** exposes a local composition by unique name or ID for the next turn. Use letter-led public binding names and scalar inputs and outputs. Set `aldente.tool_nodes` to the exact trusted classes permitted inside tools. The workbench allows only ChangeCase. All expanded steps are checked before offering the tool. Treat any remote workflow input that selects a composition as privileged.
- **Repeat Until** invokes a local composition with input `state` and optional one-based `iteration` int. Output `next` must match the state type. Output `done` is bool. Optional `report` is a string per pass. Use concrete types on the boundary. The workflow allows 256 nested composition calls and eight levels of depth. Re-entry is rejected. Repeating side effects requires care. Keep writes downstream of approval.
- HTTP GET and Fetch Webpage use PHP cURL for direct HTTPS links without per-site configuration. They accept public IPv4 HTTPS responses up to 2 MiB without redirects, custom headers or cookies. Fetch Webpage converts HTML to Markdown. Use direct text for pages requiring a browser login or JavaScript.
- **Read Text File**, **Read Image** and **Read PDF** accept relative paths beneath `aldente.document_root` (workbench `storage/app/documents`) up to 2 MiB. Use a dedicated directory containing only data accessible to operators. Extract PDF Text and PDF to Images need Poppler binaries on PATH. PDF to Images supports up to 12 pages. Attach PDF works without Poppler. Use Document Collection to combine inputs and AI Vision to attach them to a conversation.
- **Trace execution** is opt-in. A matching Studio build can open **Inspect run** on traced agent, selection and repeat nodes. The encrypted cache expires after 15 minutes. Trace sections are bounded and can contain sensitive prompts, responses and tool arguments. Binary attachments, keys and hidden model reasoning are excluded. Exposing a trace output explicitly publishes its data like any other workflow output.

Run `composer check` from the package root. Tests use a fake HTTP transport, fictional data, the real SDK loop and the real PDF renderer.
