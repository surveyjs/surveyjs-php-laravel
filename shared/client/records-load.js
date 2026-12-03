// Load Records
import { mountSurvey, page } from "./host.js";
import { bindRetry, showDataError } from "./records-demo.js";

// #region sjs:records-load.client
import { Model } from "survey-core";

// read is the only required method: one request for every order. Without capabilities, the Dynamic Panel
// pages, sorts and filters them in the browser. Without keyField and write methods, it is read-only.
const source = {
  read: () => fetch("/api/orders").then((response) => {
    if (!response.ok) throw new Error(`GET /api/orders answered ${response.status}`);
    return response.json();
  })
};

const survey = new Model(page.definition);
survey.getQuestionByName("orders").dataSource = source;   // a Dynamic Panel: 10 collapsed orders per page
// #endregion

survey.onDynamicDataError.add((_, options) => showDataError(options));
bindRetry(survey);
mountSurvey(survey);
