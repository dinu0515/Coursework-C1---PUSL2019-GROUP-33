const API = "/api";

let token = "";
let currentUser = null;

const get = id => document.getElementById(id);

function showPage(page) {
    ["loginPage", "registerPage", "dashboardPage"].forEach(id => {
        get(id).hidden = id !== page;
    });

    get("hero").hidden = page === "dashboardPage";

    showMessage("");
}

function showMessage(message, success = true) {
    get("message").textContent = message;

    get("message").style.color =
        success ? "#6ee7b7" : "#fca5a5";
}

async function request(path, method = "GET", body = null) {
    const headers = {
        "Content-Type": "application/json"
    };

    if (token) {
        headers.Authorization = `Bearer ${token}`;
    }

    const options = { method, headers };

    if (body !== null) {
        options.body = JSON.stringify(body);
    }

    const response = await fetch(API + path, options);
    const data = await response.json();

    if (!response.ok) {
        throw new Error(data.message || "Request failed");
    }

    return data;
}

get("loginForm").addEventListener("submit", async event => {
    event.preventDefault();

    try {
        const data = await request("/auth/login", "POST", {
            email: get("loginEmail").value,
            password: get("loginPassword").value
        });

        token = data.token;
        currentUser = data.user;

        event.target.reset();
        openDashboard();

    } catch (error) {
        showMessage(error.message, false);
    }
});

get("registerForm").addEventListener("submit", async event => {
    event.preventDefault();

    try {
        const data = await request("/auth/register", "POST", {
            fullName: get("fullName").value,
            email: get("registerEmail").value,
            password: get("registerPassword").value,
            userRole: get("userRole").value
        });

        event.target.reset();
        showPage("loginPage");
        showMessage(data.message);

    } catch (error) {
        showMessage(error.message, false);
    }
});

function openDashboard() {
    showPage("dashboardPage");

    get("loginNav").hidden = true;
    get("registerNav").hidden = true;
    get("logoutNav").hidden = false;

    get("welcomeTitle").textContent =
        `Welcome, ${currentUser.fullName}`;

    get("roleTitle").textContent =
        `${currentUser.role} Dashboard`;

    const menu = get("dashboardMenu");
    menu.replaceChildren();

    addMenu("My Profile", "/profile/me");

    if (currentUser.role === "Freelancer") {
        addMenu("Freelancer Profile", "/freelancer/me");
        addMenu("My Skills", "/freelancer/skills");
        addMenu("My Services", "/freelancer/services");
    }

    if (currentUser.role === "Client") {
        addMenu("Client Profile", "/client/me");
    }

    addMenu("AI Skills", "/skills");
    addMenu("AI Services", "/services");

    if (currentUser.role === "Admin") {
        addMenu("Manage Users", "/admin/users");
        addMenu("User Statistics", "/admin/statistics");
    }

    loadData("My Profile", "/profile/me");
}

function addMenu(title, path) {
    const button = document.createElement("button");

    button.textContent = title;
    button.addEventListener("click", () => {
        loadData(title, path);
    });

    get("dashboardMenu").appendChild(button);
}

async function loadData(title, path) {
    try {
        get("contentTitle").textContent = title;

        const data = await request(path);

        const result =
            data.users ??
            data.skills ??
            data.services ??
            data.statistics ??
            data.profile ??
            data.user ??
            data.freelancer ??
            data.client ??
            data;

        renderTable(result);
        addManagementControls(path, result);
        showMessage("");

    } catch (error) {
        get("dashboardContent").replaceChildren();
        showMessage(error.message, false);
    }
}

function renderTable(data) {
    const container = get("dashboardContent");
    container.replaceChildren();

    const rows = Array.isArray(data) ? data : [data];

    if (!rows.length) {
        container.textContent = "No records found.";
        return;
    }

    const columns = Object.keys(rows[0]).filter(key =>
        !["message", "PasswordHash", "token"].includes(key)
    );

    const table = document.createElement("table");
    const thead = table.createTHead();
    const header = thead.insertRow();

    columns.forEach(column => {
        const th = document.createElement("th");
        th.textContent = column;
        header.appendChild(th);
    });

    const tbody = table.createTBody();

    rows.forEach(item => {
        const row = tbody.insertRow();

        columns.forEach(column => {
            const cell = row.insertCell();
            const value = item[column];

            cell.textContent =
                value === null || value === undefined
                    ? "-"
                    : typeof value === "object"
                        ? JSON.stringify(value)
                        : String(value);
        });
    });

    container.appendChild(table);
}

function logout() {
    token = "";
    currentUser = null;

    get("dashboardContent").replaceChildren();
    get("dashboardMenu").replaceChildren();

    get("loginNav").hidden = false;
    get("registerNav").hidden = false;
    get("logoutNav").hidden = true;

    showPage("loginPage");
    showMessage("Logged out successfully");
}
function addManagementControls(path, data) {
    const profile = Array.isArray(data) ? data[0] : data;

    if (path === "/profile/me" && profile) {
        createAction("Edit Profile", () => {
            createEditor(path, "PUT", [
                ["fullName", "Full Name", profile.FullName],
                ["phoneNumber", "Phone Number", profile.PhoneNumber]
            ]);
        });
    }

    if (path === "/freelancer/me" && profile) {
        createAction("Edit Freelancer Profile", () => {
            createEditor(path, "PUT", [
                ["professionalTitle", "Professional Title", profile.ProfessionalTitle],
                ["biography", "Biography", profile.Biography],
                ["experienceYears", "Experience Years", profile.ExperienceYears, "number"],
                ["hourlyRate", "Hourly Rate", profile.HourlyRate, "number"],
                ["availabilityStatus", "Availability", profile.AvailabilityStatus, ["Available", "Busy", "Unavailable"]],
                ["country", "Country", profile.Country]
            ]);
        });
    }

    if (path === "/client/me" && profile) {
        createAction("Edit Client Profile", () => {
            createEditor(path, "PUT", [
                ["organizationName", "Organization Name", profile.OrganizationName],
                ["industry", "Industry", profile.Industry],
                ["country", "Country", profile.Country],
                ["address", "Address", profile.Address],
                ["clientType", "Client Type", profile.ClientType, ["Individual", "Organization"]]
            ]);
        });
    }

    if (path === "/freelancer/skills") {
        createAction("Add Skill", async () => {
            try {
                const catalog = await request("/skills");

                createEditor(path, "POST", [
                    ["skillId", "Select Skill", "", catalog.skills.map(s => ({
                        value: s.SkillID,
                        label: s.SkillName
                    }))],
                    ["proficiencyLevel", "Proficiency Level", "Beginner", ["Beginner", "Intermediate", "Advanced", "Expert"]],
                    ["yearsOfExperience", "Years of Experience", 0, "number"]
                ]);

            } catch (error) {
                showMessage(error.message, false);
            }
        });

        addRowActions(data, skill => {
            createEditor(`${path}/${skill.SkillID}`, "PUT", [
                ["proficiencyLevel", "Proficiency Level", skill.ProficiencyLevel, ["Beginner", "Intermediate", "Advanced", "Expert"]],
                ["yearsOfExperience", "Years of Experience", skill.YearsOfExperience, "number"]
            ]);
        }, skill => removeRecord(`${path}/${skill.SkillID}`, path));
    }

    if (path === "/freelancer/services") {
        createAction("Add Service", async () => {
            try {
                const catalog = await request("/services");

                createEditor(path, "POST", [
                    ["serviceId", "Select Service", "", catalog.services.map(s => ({
                        value: s.ServiceID,
                        label: s.ServiceName
                    }))],
                    ["servicePrice", "Service Price", 0, "number"],
                    ["deliveryDays", "Delivery Days", 1, "number"],
                    ["serviceStatus", "Service Status", "Active", ["Active", "Inactive"]]
                ]);

            } catch (error) {
                showMessage(error.message, false);
            }
        });

        addRowActions(data, service => {
            createEditor(`${path}/${service.ServiceID}`, "PUT", [
                ["servicePrice", "Service Price", service.ServicePrice, "number"],
                ["deliveryDays", "Delivery Days", service.DeliveryDays, "number"],
                ["serviceStatus", "Service Status", service.ServiceStatus, ["Active", "Inactive"]]
            ]);
        }, service => removeRecord(`${path}/${service.ServiceID}`, path));
    }

    if (path === "/admin/users") {
        addRowActions(data, user => {
            createEditor(`${path}/${user.UserID}/status`, "PUT", [
                ["accountStatus", "Account Status", user.AccountStatus, ["Active", "Inactive", "Suspended"]]
            ]);
        });
    }
}

function createAction(label, action, parent = get("dashboardContent")) {
    const button = document.createElement("button");

    button.type = "button";
    button.textContent = label;
    button.style.margin = "12px 8px 0 0";
    button.addEventListener("click", action);

    parent.appendChild(button);
}

function addRowActions(data, editAction, deleteAction) {
    if (!Array.isArray(data) || !data.length) return;

    const table = get("dashboardContent").querySelector("table");

    if (!table) return;

    const heading = document.createElement("th");
    heading.textContent = "Actions";

    table.tHead.rows[0].appendChild(heading);

    Array.from(table.tBodies[0].rows).forEach((row, index) => {
        const cell = row.insertCell();

        createAction("Edit", () => editAction(data[index]), cell);

        if (deleteAction) {
            createAction("Delete", () => deleteAction(data[index]), cell);
        }
    });
}

function createEditor(path, method, fields) {
    document.getElementById("managementForm")?.remove();

    const form = document.createElement("form");

    form.id = "managementForm";
    form.style.marginTop = "25px";
    form.style.maxWidth = "600px";

    const heading = document.createElement("h3");

    heading.textContent =
        method === "POST" ? "Add Record" : "Update Details";

    form.appendChild(heading);

    const controls = [];

    fields.forEach(([key, label, value, type]) => {
        const labelElement = document.createElement("label");

        labelElement.textContent = label;
        labelElement.htmlFor = `edit-${key}`;

        let input;

        if (Array.isArray(type)) {
            input = document.createElement("select");

            type.forEach(item => {
                const option = document.createElement("option");

                option.value =
                    typeof item === "object" ? item.value : item;

                option.textContent =
                    typeof item === "object" ? item.label : item;

                input.appendChild(option);
            });

            if (value !== "") {
                input.value = value;
            }

            input.required = true;

        } else {
            input = document.createElement("input");

            input.type = type || "text";
            input.value = value ?? "";

            if (type === "number") {
                input.min = key === "deliveryDays" ? "1" : "0";

                input.step =
                    ["servicePrice", "hourlyRate"].includes(key)
                        ? "0.01"
                        : "1";

                input.required = true;
            }
        }

        input.id = `edit-${key}`;

        form.appendChild(labelElement);
        form.appendChild(input);

        controls.push({ key, input, type });
    });

    const saveButton = document.createElement("button");

    saveButton.type = "submit";
    saveButton.textContent = "Save Changes";

    form.appendChild(saveButton);

    createAction("Cancel", () => form.remove(), form);

    const title = get("contentTitle").textContent;

    const refreshPath = path.startsWith("/admin/users")
        ? "/admin/users"
        : path.startsWith("/freelancer/skills")
            ? "/freelancer/skills"
            : path.startsWith("/freelancer/services")
                ? "/freelancer/services"
                : path;

    form.addEventListener("submit", async event => {
        event.preventDefault();

        const body = {};

        controls.forEach(({ key, input, type }) => {
            body[key] =
                type === "number" ||
                    ["skillId", "serviceId"].includes(key)
                    ? Number(input.value)
                    : input.value;
        });

        try {
            const result = await request(path, method, body);

            await loadData(title, refreshPath);

            showMessage(result.message);

        } catch (error) {
            showMessage(error.message, false);
        }
    });

    get("dashboardContent").appendChild(form);

    form.scrollIntoView({
        behavior: "smooth",
        block: "nearest"
    });
}

async function removeRecord(path, refreshPath) {
    if (!confirm("Are you sure you want to delete this record?")) {
        return;
    }

    try {
        const result = await request(path, "DELETE");

        await loadData(
            get("contentTitle").textContent,
            refreshPath
        );

        showMessage(result.message);

    } catch (error) {
        showMessage(error.message, false);
    }
}