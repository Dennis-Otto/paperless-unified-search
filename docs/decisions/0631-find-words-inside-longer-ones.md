---
description: "Why a search also shows the documents that hold its words inside longer ones, behind those that the words find by themselves, and why the line of a result begins with what its title leaves out."
---

# Find words inside longer ones, and say first why a document is a result

- Status: accepted
- Date: 2026-12-23

## Context

A search in Nextcloud goes to Paperless in its advanced syntax, the parameter `query`, which finds whole words, after stemming. German joins its words: someone who looks for `Rechnung Zahnarzt 2025` finds the letter that says these three words, and not the *Zahnarztrechnung* itself. Nextcloud also searches while people type, 300 milliseconds after the last key, and a half-typed word such as `zahnar` finds nothing. The same people find the document in Paperless, whose own search field uses the simple mode, the parameter `text`: every word, also inside a longer one, in the title or the text.

A result then says too little. Nextcloud shows about 50 characters of the line below a title on a computer and about 30 on a phone, which the date, the correspondent, the type and the tags fill. The words that Paperless found came last and never showed, so that a scan with the title *Scan_20250314* gave no reason why it was a result.

## Options

1. **Ask Paperless in its simple mode only.** One request, but no fields, phrases and wildcards, no stemming, and no match in the correspondent, the type and the tags: searches that work today would find less.
2. **Add a wildcard to each word,** `(rechnung OR rechnung*)`. One request and one ranking, but only the beginnings of words, other documents in front of those that the words mean, and no excerpt for a wildcard.
3. **Go on in the simple mode where the words end.** The ranking of the words stays as it is, and what the simple mode finds beyond it follows.

## Decision

Option 3. When the ranking of the words ends before the page of results is full, the search goes on in the ranking of the simple mode, from its first page, with the same filters, the same files and the same budgets.

- **Each document once.** For the hits with a file of the user, the app asks Paperless which of them the words find, `query` with `id__in`, and leaves those out. The question needs no memory of the pages before, so it holds for every page. When the words found no document at all, it is left out.
- **A cursor of its own.** The sealed cursor ([decision 0016](0016-page-on-only-to-a-result-that-the-user-may-open.md)) of a page in the second ranking belongs to another question than one in the first, so neither opens the other. A next page still follows only for a result that the user may open.
- **It only adds.** Its requests get 3 seconds and one try. Their failure costs nothing else: what the words found stays, the history of the problems notes nothing, and the searches don't rest ([decision 0018](0018-rest-the-search-after-a-request-without-answer.md)).
- **Plain words only,** letters and digits, one with three characters or more. A term with a field, a quote, a wildcard or an operator means what it says.
- **Paperless 3 only.** Paperless 2 ignores `text` and would list every document; wildcards at both ends of a word make it read its whole index of words.
- **Not for what users save.** The search on the dashboard and the notifications keep to the words, since nobody looks at such a list to judge a doubtful match.
- **The line says first what the title leaves out.** When the title, the date and the names of the document hold every word of the term, the line stays as it was. Otherwise the excerpt comes right after the date and the correspondent, and the type and the tags after it. The excerpt begins up to 24 characters before the place that shows the most different words of the term.

**Try a search** and `occ paperless_unified_search:search` list the same documents in the same order.

## Consequences

- A search whose words find less than a page costs Paperless one or two more requests. The simple mode compares the words with the list of all words of the index, which takes Paperless milliseconds; its own web interface asks the same with every key.
- Short words are inside many others: `auto` also finds *automatic*, behind every document with the word itself. The excerpt marks whole words only, so such a result names its file instead.
- What a user can learn about the documents of others keeps its kind and its bound ([decision 0017](0017-search-further-while-a-page-has-no-result.md)): the second ranking counts against the same budget of pages and time.
- The contract tests check against Paperless-ngx 3 that the simple mode finds a part of a word, and that `id__in` narrows `query`.
