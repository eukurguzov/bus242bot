*** Important ***
I don't need a vibe coding. Please do it step by step. I wanna see and control the process.


Project: ZET Bus 242 – GTFS Importer and Telegram Bot
1. Project goal

Build a small, reliable Laravel application for personal and family use.

The application should allow users to check when the next bus on ZET route 242 (Zagreb, Croatia) departs from one predefined bus stop.

The primary use case:

A family member opens Telegram, sends /bus, and receives the next scheduled departures from our home bus stop.

This is intentionally a small project. Do not introduce unnecessary abstractions, complicated architecture, microservices, or excessive dependencies.

The goal is to write clean, maintainable, professional Laravel code while keeping the application simple.

2. First step: inspect the existing project

Before making changes:

Inspect the Laravel version and PHP version.
Inspect existing migrations, models, commands, and configuration.
Review the existing ImportZetGtfs Artisan command.
Identify what can be reused and what should be refactored.
Do not overwrite or remove existing functionality without a good reason.

Explain the proposed implementation briefly before making substantial changes.

3. GTFS data source

Use the official ZET GTFS source:

https://www.zet.hr/gtfs-scheduled/latest

The previously used URL https://www.zet.hr/gtfs/gtfs.zip is incorrect.

Download the archive using Laravel HTTP Client.

Requirements:

Configure the URL through config/services.php.
Use connection and request timeouts.
Use retries for temporary network failures.
Do not disable SSL verification.
Stream the download to a temporary file instead of loading the complete archive into memory.
Validate the ZIP archive before extraction.
Protect against ZIP path traversal.
Extract into a clean temporary directory.
Check that the required GTFS files exist.
Handle download and extraction failures gracefully.
Clean up temporary files after successful or failed processing.
4. Scope of GTFS import

Initially, support only ZET route 242.

Do not import other routes.

Read the following GTFS files:

routes.txt
trips.txt
stops.txt
stop_times.txt
calendar.txt
calendar_dates.txt

Filter the dataset to route 242.

Import only the stops and trips required for this route.

Important: GTFS service calendars must be supported. A trip may exist in the archive without operating on a particular date.

Implement calendar handling correctly, including exceptions and holidays.

GTFS times may exceed 24:00:00. Preserve their original values and do not treat them as ordinary clock times.

5. Database design

Keep the database minimal.

Use these tables:

trips
trip_id
service_id
trip_headsign (nullable)
direction_id (nullable)
stops
stop_id
name
stop_lat (nullable)
stop_lon (nullable)
stop_times
trip_id
stop_id
arrival_time (nullable)
departure_time (nullable)
stop_sequence

Add appropriate indexes and unique constraints.

services
service_id
monday
tuesday
wednesday
thursday
friday
saturday
sunday
start_date
end_date
service_exceptions
service_id
date
exception_type

Use appropriate Laravel migrations.

Do not create a generic GTFS framework or unnecessary database tables.

6. Import reliability

The importer must be safe to run repeatedly.

Requirements:

Do not leave the database partially updated if an import fails.
Do not truncate production tables before validating the new archive.
Use database transactions where appropriate.
Use batch inserts/upserts instead of individual queries in loops.
Avoid loading large CSV files entirely into memory.
Use SplFileObject or an equivalent streaming CSV parser.
Support quoted CSV fields and UTF-8 BOM.
Validate required CSV columns.
Handle missing or malformed data with meaningful error messages.

Prefer a simple staging/import strategy if needed to ensure that the previous working timetable remains available until the new import succeeds.

Avoid overengineering this process.

7. Laravel architecture

Keep the architecture straightforward.

Recommended structure:

app/Console/Commands/ImportZetGtfs.php
app/Services/ZetGtfsImporter.php
app/Services/BusDepartureService.php

The Artisan command should coordinate the import and report progress.

The GTFS importer should handle downloading, extraction, parsing, and database importing.

The departure service should handle timetable queries and calendar calculations.

Use Laravel conventions and dependency injection.

Do not introduce repository interfaces, factories, DTO layers, or additional packages unless there is a concrete benefit.

8. Telegram bot functionality

Implement a simple Telegram bot.

Initially, only one command is needed:

/bus

The bot should return the next scheduled departures from one predefined home bus stop on route 242.

Example response:

🚌 ZET 242

Next departures:

07:15 07:45 08:15 08:45

Use the actual timetable data. These times are illustrative only.

Requirements:

The home stop ID must be configurable through .env.
The bot token must be stored in .env.
Do not hardcode secrets.
Use the Europe/Zagreb timezone.
Return the next 3–5 departures.
Only include trips operating on the requested date.
Correctly handle weekends, holidays, and calendar exceptions.
Return a friendly message when no more departures are available.
Handle Telegram API errors gracefully.

Do not implement user registration, multiple routes, multiple stops, administration panels, or unnecessary features.

9. Departure calculation

Implement a method similar to:

getNextDepartures(string $stopId, CarbonInterface $dateTime, int $limit = 5): Collection

It should:

Determine active GTFS services for the requested date.
Apply calendar exceptions.
Find trips belonging to active services.
Find departures from the configured stop.
Filter departures occurring after the current time.
Sort chronologically.
Return the requested number of departures.

Handle GTFS times exceeding 24 hours correctly.

Make sure the service uses the correct local timezone.

10. Testing

Write meaningful PHPUnit tests for:

CSV parsing.
UTF-8 BOM handling.
Route 242 filtering.
Trip filtering.
GTFS times exceeding 24 hours.
Weekday service calendars.
Weekend service calendars.
Added and removed calendar exceptions.
Finding the next departures.
No departures remaining for the day.

Use fixtures or mocked HTTP responses rather than downloading the actual archive in automated tests.

Do not make tests dependent on live ZET or Telegram services.

11. Code quality

Follow these principles:

Use strict and appropriate PHP types.
Use clear method and variable names.
Avoid unnecessary comments.
Handle exceptions explicitly.
Use Laravel logging where useful.
Avoid duplicated logic.
Keep methods focused and reasonably short.
Follow the existing project's coding conventions.
Do not introduce dependencies without justification.
12. Implementation plan

Work incrementally.

Suggested order:

Inspect the existing Laravel project.
Review and refactor the current GTFS command.
Implement safe downloading and ZIP extraction.
Implement reusable CSV parsing.
Create or update database migrations.
Import route 242 trips and stops.
Import stop times.
Implement service calendars and exceptions.
Implement the departure query service.
Implement Telegram /bus.
Add tests.
Document installation and configuration.

After each major stage:

Run relevant tests.
Run Laravel Pint if available.
Report which files were changed.
Explain important technical decisions.
Identify any remaining issues.

Do not implement all stages blindly if an earlier stage reveals problems with the actual ZET GTFS data.

13. Definition of done

The project is complete when:

I can execute php artisan zet:import-gtfs.
The command downloads and validates the current ZET GTFS archive.
Only route 242 is imported.
Existing timetable data is not lost if the import fails.
The database contains correct stops, trips, departure times, and service calendars.
I can execute a departure query for my configured home stop.
Telegram /bus returns the next scheduled departures.
The implementation is covered by meaningful automated tests.
Important constraint

Keep this project small.

Do not optimize for hypothetical future requirements.

Build only what is needed for a reliable family-use application, but implement it with professional Laravel practices.

Before adding complexity, explain why it is necessary.
