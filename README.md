# Doc Extract

An AI-powered document extraction service built with Laravel. Upload a PDF invoice, extract structured data with Google Gemini, review uncertain results, and index document content for retrieval.

## Problem

Manually transferring information from invoices into structured records is slow and error-prone. Doc Extract automates extraction while treating AI-generated data as untrusted input.

The application stores extraction results and confidence information, supports human correction, and uses background jobs to separate long-running AI operations from HTTP requests.

## How It Works

1. A user uploads a PDF through a Vue and Inertia.js interface.
2. Laravel validates the upload, stores the file, creates a document record, and dispatches an extraction job.
3. A queued worker sends the PDF directly to Gemini for multimodal extraction, without a separate OCR step.
4. The application validates the returned structure and stores the extracted fields, raw response, confidence score, token usage, latency, and estimated API cost.
5. The document is marked for review or validation according to its confidence score.
6. After a user corrects and approves the extracted data, a background job indexes the document into text chunks with embedding vectors.

## Validation Rules

A document is validated automatically only if all of these pass; otherwise it goes to review:

- overall and per-field confidence of at least 80
- vendor name, invoice number and a positive numeric total are present
- vendor name, invoice number, due date and line descriptions have a plausible format (no stray symbols, placeholders or impossible dates)
- line items are consistent and match the total, with or without tax
- no other invoice of the same user has the same vendor and number

These checks cannot detect a value that was read wrongly but is still consistent.

## Review Agent

When an extraction needs review, a queued job starts an agent that investigates it. Gemini chooses which checks to run through function calling and ends with a recommendation:

| Tool | What it does |
| --- | --- |
| `check_totals` | Recomputes line items and compares them with the total |
| `find_duplicates` | Looks for the same vendor and invoice number |
| `supplier_history` | Reads recent validated or approved invoices from the vendor |
| `submit_review` | Returns a verdict, a summary and optional suggested changes |

Limits enforced by the code:

- Tools are read-only, take no arguments from the model, and only see the document owner's data.
- At most 6 model calls and a 60-second budget.
- Every tool call is logged and stored with the review.
- The final answer is validated; the agent cannot change or approve a document. A person does that.
- The agent does not see the PDF.

Run `php artisan migrate` to create the `agent_reviews` table, then restart Horizon.

## Key Engineering Decisions

- **Asynchronous processing:** Long-running AI requests are handled by queue workers rather than blocking the upload request.
- **Separation of concerns:** Controllers, jobs, extraction services, embedding services, and indexing logic have distinct responsibilities.
- **AI output validation:** Gemini responses are checked before their extracted fields are accepted.
- **Human oversight:** Low-confidence results can be reviewed instead of being accepted automatically.
- **Retry and failure handling:** The extraction job defines retry attempts, backoff intervals, and a failure path.
- **API cost awareness:** Token usage, latency, and estimated cost are recorded for analysis.
- **Access control:** Laravel authentication and document ownership policies restrict access to individual users' documents.
- **Repeatable indexing:** Existing chunks are deleted before re-indexing, avoiding stale chunks after successful re-indexing.

## Tech Stack

- **Backend:** PHP, Laravel
- **Frontend:** Vue 3, Inertia.js
- **Queues:** Redis, Laravel Horizon
- **AI extraction:** Google Gemini multimodal API
- **Embeddings:** Gemini embedding API
- **Authentication:** Laravel Breeze
- **Testing:** PHPUnit or the test framework configured by the project, Laravel HTTP fakes, and database-backed feature tests

## Current Status

Implemented components include:

- PDF upload and document persistence
- Background extraction jobs
- Gemini-based structured extraction
- Confidence-based document status handling
- Extraction metadata and cost calculation
- Document ownership authorization
- Document chunking and embedding generation
- Automated tests for key extraction, indexing, embedding, and authorization behaviour

The end-to-end review interface, operational resilience, and deployment readiness should be assessed against the current application before being described as complete.

## Known Limitations

- Extraction has been tested against invoice PDFs; contract extraction should not be considered verified until tested separately.
- AI extraction quality depends on the document, prompt, and model response. Confidence scores are indicators, not guarantees of correctness.
- Embedding and extraction requests depend on the availability, rate limits, and pricing of the external Gemini API.
- Production deployment would require further assessment of monitoring, concurrency, data retention, sensitive document handling, and queue operations.

## Setup

### Requirements

- PHP ^8.3
- Composer
- Node.js and npm (use versions compatible with your package.json)
- Redis
- A Google Gemini API key from Google AI Studio

The project uses Laravel ^13.17, Laravel Horizon for queue management, and Predis as the Redis client.

### Installation

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Configure the following environment variables in `.env`, using the names expected by `config/services.php`:

```dotenv
GEMINI_API_KEY=your-key-here
GEMINI_MODEL=your-configured-model
QUEUE_CONNECTION=redis
REDIS_CLIENT=predis
```

Configure the embedding model and pricing variables required by config/services.php as well.

Run database migrations and build the frontend:

```bash
php artisan migrate
npm run build
```
Ensure Redis is running before starting Horizon.

### Running Locally

Start the application and its development processes:

```bash
composer run dev
```

Make sure Redis is running before starting the application. This command starts the Laravel server, Vite, application logs, and Laravel Horizon.

Open [http://localhost:8000](http://localhost:8000) in your browser.

### Using the Application

1. **Create an account:** Click **Register** on the welcome page and complete the registration form. If you already have an account, click **Log in** instead.
2. **Open the document area:** After logging in, navigate to [http://localhost:8000/documents](http://localhost:8000/documents).
3. **Upload a PDF:** Use the document upload form to select a PDF invoice and choose the document type, then submit the form.
4. **Wait for extraction:** Laravel Horizon processes the document asynchronously using the Gemini API. The request does not need to remain open while extraction runs.
5. **Review the result:** Open the document from the documents list to inspect its extraction results and current status.

**Requirements for testing:** Configure a valid Gemini API key and ensure Redis and the Horizon worker are running. Extraction results and processing time depend on the document and the external API.

Note: The available actions and review workflow depend on the features currently implemented in the application.

### Running Tests

```bash
php artisan test
```

## Author

**Barbara Palumbo**
Backend & Full-Stack Software Developer

[LinkedIn](https://www.linkedin.com/in/barbara-palumbo-b3356a18b)

## License

This project is licensed under the [MIT License](LICENSE).
