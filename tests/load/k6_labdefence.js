import http from 'k6/http';
import {check, sleep} from 'k6';
import exec from 'k6/execution';

// Read-only HTTP concurrency harness for the fixture created by cli/r23_scenario.php.
// It deliberately does not submit booking, grading or schedule-changing forms.

const BASE_URL = String(__ENV.BASE_URL || '').replace(/\/$/, '');
const CMID = __ENV.CMID || '';
const R23_TOKEN = String(__ENV.R23_TOKEN || '').trim();
const PASSWORD = __ENV.QA_PASSWORD || 'R23-QA!2026-Strong-Test-Password';
const STUDENT_COUNT = Math.max(1, parseInt(__ENV.STUDENT_COUNT || '1000', 10));
const TRAINER_COUNT = Math.max(1, parseInt(__ENV.TRAINER_COUNT || '10', 10));
const STUDENT_VUS = Math.max(1, parseInt(__ENV.STUDENT_VUS || '60', 10));
const TRAINER_VUS = Math.max(1, parseInt(__ENV.TRAINER_VUS || '10', 10));
const COORDINATOR_VUS = Math.max(1, parseInt(__ENV.COORDINATOR_VUS || '2', 10));
const DURATION = __ENV.DURATION || '5m';

if (!BASE_URL || !CMID || !R23_TOKEN) {
    throw new Error('BASE_URL, CMID and R23_TOKEN are required. See tests/load/README.md.');
}

export const options = {
    scenarios: {
        students: {
            executor: 'constant-vus',
            exec: 'studentFlow',
            vus: STUDENT_VUS,
            duration: DURATION,
            gracefulStop: '15s',
        },
        trainers: {
            executor: 'constant-vus',
            exec: 'trainerFlow',
            vus: TRAINER_VUS,
            duration: DURATION,
            gracefulStop: '15s',
        },
        coordinators: {
            executor: 'constant-vus',
            exec: 'coordinatorFlow',
            vus: COORDINATOR_VUS,
            duration: DURATION,
            gracefulStop: '15s',
        },
    },
    thresholds: {
        http_req_failed: ['rate<0.01'],
        checks: ['rate>0.99'],
        'http_req_duration{surface:student}': ['p(95)<1500'],
        'http_req_duration{surface:trainer}': ['p(95)<1800'],
        'http_req_duration{surface:coordinator}': ['p(95)<2500'],
    },
};

const state = {};

function normalizedToken() {
    return R23_TOKEN.replace(/[^a-zA-Z0-9_-]/g, '_').toLowerCase();
}

function usernameFor(role) {
    const token = normalizedToken();
    if (role === 'coordinator') {
        return `r23qa_${token}-coord`;
    }
    if (role === 'trainer') {
        const ordinal = ((exec.vu.idInTest - 1) % TRAINER_COUNT) + 1;
        return `r23qa_${token}-t${ordinal}`;
    }
    const ordinal = ((exec.vu.idInTest - 1) % STUDENT_COUNT) + 1;
    const suffix = String(ordinal).padStart(2, '0');
    return `r23qa_${token}-s${suffix}`;
}

function login(role) {
    const key = `${role}:${exec.vu.idInTest}`;
    if (state[key]) {
        return;
    }

    const loginPage = http.get(`${BASE_URL}/login/index.php`, {
        tags: {surface: 'login'},
        redirects: 2,
    });
    const tokenMatch = loginPage.body && loginPage.body.match(/name="logintoken"\s+value="([^"]+)"/i);
    const loginToken = tokenMatch ? tokenMatch[1] : '';
    check(loginPage, {
        'login page loaded': response => response.status === 200,
        'login token found': () => loginToken !== '',
    });

    const response = http.post(`${BASE_URL}/login/index.php`, {
        username: usernameFor(role),
        password: PASSWORD,
        logintoken: loginToken,
    }, {
        redirects: 5,
        tags: {surface: 'login'},
    });
    const ok = check(response, {
        [`${role} login succeeds`]: res => res.status === 200 && !/name="username"/i.test(res.body || ''),
    });
    if (!ok) {
        throw new Error(`Login failed for ${usernameFor(role)}. Check R23_TOKEN/QA_PASSWORD and Moodle auth settings.`);
    }
    state[key] = true;
}

function getPage(path, surface, name) {
    const response = http.get(`${BASE_URL}${path}`, {
        tags: {surface, page: name},
        redirects: 3,
    });
    check(response, {
        [`${name} returns 200`]: res => res.status === 200,
        [`${name} stays authenticated`]: res => !/\/login\/index\.php/.test(res.url || ''),
        [`${name} has no Moodle exception`]: res => !/(Exception -|Coding error detected|Debug info:)/i.test(res.body || ''),
    });
    return response;
}

export function studentFlow() {
    login('student');
    getPage(`/mod/labdefence/view.php?id=${CMID}`, 'student', 'student activity');
    sleep(1 + Math.random() * 2);
}

export function trainerFlow() {
    login('trainer');
    getPage(`/mod/labdefence/view.php?id=${CMID}`, 'trainer', 'trainer activity');
    getPage(`/mod/labdefence/schedule.php?id=${CMID}&view=day`, 'trainer', 'trainer schedule');
    sleep(1 + Math.random() * 2);
}

export function coordinatorFlow() {
    login('coordinator');
    const iteration = exec.scenario.iterationInTest % 5;
    if (iteration === 0) {
        getPage(`/mod/labdefence/schedule.php?id=${CMID}&view=week`, 'coordinator', 'schedule week');
    } else if (iteration === 1) {
        getPage(`/mod/labdefence/schedule.php?id=${CMID}&view=day`, 'coordinator', 'trainer schedule');
    } else if (iteration === 2) {
        getPage(`/mod/labdefence/schedule.php?id=${CMID}&view=builder`, 'coordinator', 'schedule builder');
    } else if (iteration === 3) {
        getPage(`/mod/labdefence/labitems.php?id=${CMID}`, 'coordinator', 'laboratory settings');
    } else {
        getPage(`/mod/labdefence/meetingresources.php?id=${CMID}`, 'coordinator', 'meeting places');
    }
    sleep(1 + Math.random() * 2);
}
