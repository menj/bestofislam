# Best of Islam | AdSense content review and repair

Use this entire document as the task prompt for an AI coding and editorial assistant.

## Assignment

Work in [remotive-man/bestofislam](https://github.com/remotive-man/bestofislam), the Twenty Twenty-Five child theme for [Best of Islam](https://bestofislam.org/). Act as a WordPress developer and editor experienced in Islamic studies and comparative religion. The publisher received the exact AdSense notice **“Low value content”**. It identifies a category. Google supplied no specific URL or cause in that wording. Treat each suspected cause below as a question to investigate.

Inspect the current revision, implement verified corrections in a review branch, run the checks and provide a reviewable pull request. Follow existing repository conventions. Work through all phases that the available sources and permissions allow. Keep a record of anything requiring editorial verification, WordPress access or a live deployment. Leave deployment and AdSense resubmission to separate authorisation.

## Preserve the publication

- Keep every article a numbered listicle. Preserve the numerical headline, number and order of arguments, entry IDs, jump list, native contents navigation, voting and structured list data. When a count disagrees, check the intended argument before making a correction.
- Preserve author attribution exactly. Keep the author ID and display name, byline, profile, biography, About attribution, author links, author card and all authorship schema. Compare those fields before and after. Do not invent writers, credentials, reviewers or review dates.
- Keep the Islamic apologetics perspective, the editorial “we”, British English, appropriate Arabic, honorifics, transliterations and the treatment of al Faruqi. Consult the repository's editorial guidance. Support claims with evidence and distinguish the author's conclusions from quotations and historical findings.
- Preserve the visual identity, accessibility features, image credits, legitimate citations, stable article addresses, publication dates and future schedules. Keep useful original material and editor changes intact. Never force a seed refresh over a customised WordPress record.
- Avoid padding, arbitrary length requirements, blanket noindex rules, mechanical paraphrases and changes intended to fool automated reviewers. Serve readers and crawlers the same material.

## Check current guidance

Read [AdSense content and user experience](https://support.google.com/adsense/answer/10015918), [page readiness](https://support.google.com/adsense/answer/7299563), [approval issues](https://support.google.com/adsense/answer/81904), [publisher policies](https://support.google.com/adsense/answer/10502938) and [low-value inventory](https://support.google.com/publisherpolicies/answer/11112688). Use Google's [people-first content](https://developers.google.com/search/docs/fundamentals/creating-helpful-content), [spam](https://developers.google.com/search/docs/essentials/spam-policies) and [generative AI](https://developers.google.com/search/docs/fundamentals/using-gen-ai-content) guidance as separate Search references. Distinguish policy, recommendations and your editorial judgement. Never claim that numbered titles, a common layout or an author name establish the reason for rejection.

## 1. Establish the baseline

Read README.md, docs/SSOT.md, docs/UPGRADING.md, the changelog, the content and glossary sync code and the CI workflow. Run the existing content, voice and quality checks before editing. Track the revision, date and environment of each result.

Inventory the current article bodies in content/, metadata and scheduling in inc/data/seed.json, abstracts, questions, glossary JSON, pages and templates. Where available, compare with published URLs, WordPress records and XML sitemaps. Count scheduled, unlisted and published items separately. The first public snapshot showed 234 articles and 828 glossary entries. Recount them. The repository also holds future articles.

Include the homepage, section archives, categories, tags, authors, search, filters, pagination, attachments, glossary letter pages, memes, contact forms, empty and error screens. Identify the component responsible for each rendered view and whether ad code can run there.

## 2. Judge each page on its merits

For each content URL, record answers to these questions.

1. What does a reader come here to learn?
2. Where does the page give a direct answer?
3. What evidence, explanation or comparison does BOI contribute?
4. Which nearby page serves a similar purpose, and why should both exist?
5. Can the reader check the key claim against the cited source?
6. What would a reader still need to look up elsewhere?
7. Would this page help someone who arrived directly, without ads or a search engine?

Record a reasoned decision to keep, improve, combine or exclude from advertising. Leave sound work alone. Label mechanical flags separately from reviewed findings. Never pass off a word count, a link check or a completed script as a source review.

## 3. Repair the glossary

Start with Amana/Amanah, Hijra/Hijrah, Jizya/Jizyah, Akhira/Akhirah al- and Jahiliyya/Jahiliyyah al-. Examine other candidates using Arabic, transliteration, meanings, roots, aliases and reader intent. Shared Arabic letters can represent distinct words. Preserve separate entries for distinct concepts and explain the difference when useful.

For a confirmed duplicate, choose a stable destination using links, relevance and available traffic data. Write one useful entry combining the unique information, examples, Arabic witnesses, dictionary excerpts, references, image credits and relevant links. Keep spelling variants searchable. Fix related terms, article links, autocomplete, previous and next links, schema, canonical URLs and sitemaps. Remove self-links. Provide a direct permanent redirect through the existing Rank Math integration. Check for cycles and chains.

Protect local changes and retain a reversible migration path. Confirm the destination exists and is public before retiring a source. Test clean installs, upgrades, retries, interrupted batches and editor-modified pages. Record unresolved conflicts for the owner. Never permanently delete an edited entry.

Improve weak definitions with the examples, primary sources, language notes, contrasting uses or historical context the term actually needs. Retain relevant material from *Toward Islamic English*. Avoid giving every entry the same headings or a minimum word count.

## 4. Improve articles while keeping the listicles

Read each opening, abstract, numbered argument, conclusion and source list together. Keep an excerpt useful to general readers and an abstract useful to someone assessing the evidence. Lead with the objection, a primary text, a historical incident, a number or a precise question. Remove repeated announcements such as “This article aims to provide context to” where they delay the argument. Give each point a distinct job. Keep useful navigation labels and vary conclusions when the subject warrants it. Write short, direct paragraphs. Avoid generic calls to action, em dashes, inflated language and forced contrasts.

Show the work. For example, examine the source table behind the Bill Warner article, identify its units, reproduce the arithmetic and explain what changes when one category is excluded. Where warranted use an accessible HTML comparison table, a dated sequence of events or parallel primary texts. Do not manufacture a finding to fill a template.

Check relevant overlap with bismikaallahuma.org, abrahamic-religions.com, <a href="https://thebible.exposed/bible/genesis/1/">the Bible reference site</a>, injil.help and compelling-evidence.com. Compare complete passages in context. Preserve quotations and useful cross-references. Give a BOI article its own analysis where it restates another treatment. Do not infer copying from shared subject matter.

## 5. Verify sources and repair corrupted text

Check scriptural references, translations, hadith collections and gradings, Arabic, Hebrew and Greek text, dates, named editions, manuscript identifiers, page numbers, DOI links and statistical calculations. Read the relevant passage. Record the source, location, supporting detail and any uncertainty. Preserve opposing arguments accurately. Separate evidence from inference. Never invent a citation or mark one verified on the strength of its URL.

Investigate the malformed “400 CE,000” in the manuscript question and “100 CE,000” in the libraries article. Verify what each source counts before changing figures. Check stored text and rendered output separately. Scan for damaged thousands separators, dates, decimal numbers, verse ranges, identifiers, HTML entities, Unicode, duplicate honorifics and nested links. Fix any generating process found and add regression cases for legitimate dates and numbers.

## 6. Repair navigation and publishing

Trace the footer's “Questions answered” link. The original /faq/ request reached /glossary/faqaha/. Preserve the editorial FAQ at /frequently-asked-questions/ and link straight to the answers. Test question anchors, the homepage fallback, the post panel, the schema graph, old URLs and the published status of answering articles. Keep drafts and unlisted posts out of all public lists.

Review menus, reading order, related posts, breadcrumbs, search, pagination, mobile controls, glossary suggestions and in-text links. Keep ordinary words such as the verb “trust” free of irrelevant automatic links. Preserve deliberate links and keep generated links out of existing anchors and code. Test keyboard use, mobile tables, Arabic text and essential navigation with JavaScript disabled.

Check title and metadata duplication, canonicals, robots rules, XML sitemaps, correct HTTP status, structured data, image credits and page performance. Avoid duplicate graphs when Rank Math is active. Confirm that structured data describes what readers see.

## 7. Review ad placement separately

Identify where ad code actually enters the site, including external plugins and Auto ads. Keep ads off empty screens and pages that only handle navigation or actions. Review thin archives, search results, forms and image-only pages individually. Use the real integration if available. Document any account-level settings that cannot be inspected. Do not add ad code or change indexing simply to simulate compliance.

## 8. Validate, document and report

Keep regression checks for invalid numbers, missing destinations, duplicate terms, article counts, damaged references and formatting. Flag repeated phrasing for editorial review. Keep article seed checksums current using the repository generator. Respect WordPress fingerprints, glossary versioning and scheduled sync. Run at least:

    python3 bin/check-content.py --summary
    python3 bin/check-voice.py
    python3 bin/audit-quality.py --json /tmp/boi-quality.json
    php bin/seed-manifest.php
    for f in functions.php inc/*.php; do php -l "$f" || exit 1; done
    for t in tests/*-test.php; do php "$t" || exit 1; done
    git diff --check

Run PHP tests under PHP 8.4. Recheck the content after regenerating the manifest. Review the diff for unintended author, article, date, image and schema changes. Test the release in WordPress when available. Identify any checks that remain pending.

Update README.md, readme.txt, CHANGELOG.md, docs/SSOT.md and docs/UPGRADING.md where applicable. Keep the editorial guidance and content audit alongside the existing project records. Provide a reproducible content inventory, redirect map and citation review log. Include URL, issue, evidence, action, verification status and remaining work. Keep private data out of the public repository.

Compare before and after counts for content surveyed, individually reviewed articles, merged entries, links repaired, sources verified, outstanding conflicts and advertising exclusions. Distinguish code changes, tests, deployment and live verification. Give a reasoned readiness assessment. Never guarantee approval or request another review automatically.
