// Page, Sort, and Filter on the Server
import { mountSurvey, page } from "./host.js";
import { bindRetry, showDataError } from "./records-demo.js";

// #region sjs:records-query.client
import { Model, toFilterTree } from "survey-core";

async function post(url, body) {
  const response = await fetch(url, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) });
  const answer = await response.json().catch(() => null);
  if (!response.ok) throw new Error(answer?.error ?? `POST ${url} answered ${response.status}`);
  return answer;
}

// The server pages, sorts and filters: each page, sort or filter change is one request for one page
const source = {
  capabilities: { paging: true, sorting: true, filtering: true },
  // The filter goes as a JSON tree, never as expression text: the server reads values, not query text
  read: ({ skip, take, filter, sort }) =>
    post("/api/orders/query", { skip, take, filter: toFilterTree(filter), sort })
      .then(({ records, total }) => ({ records, total })),
  // Optional: how many orders a filter matches, for the Filter Control's "Show N items"
  count: (filter) => post("/api/orders/count", { filter: toFilterTree(filter) }).then(({ total }) => total)
};

const survey = new Model(page.definition);
survey.getQuestionByName("orders").dataSource = source;
// #endregion

survey.onDynamicDataError.add((_, options) => showDataError(options));
bindRetry(survey);
mountSurvey(survey);
