# DOTA 2 Dashboard

![DOTA 2 Dashboard](https://img.shields.io/badge/DOTA_2-API_Dashboard-red?style=for-the-badge&logo=dota2)
![PHP](https://img.shields.io/badge/PHP-777BB4?style=for-the-badge&logo=php&logoColor=white)
![TailwindCSS](https://img.shields.io/badge/Tailwind_CSS-38B2AC?style=for-the-badge&logo=tailwind-css&logoColor=white)

DOTA 2 Dashboard is a comprehensive web application that visualizes player statistics, match history, and performance metrics using the **[OpenDota API](https://docs.opendota.com/)**. Built with a lightweight backend in PHP and a fully responsive frontend utilizing HTML, JS, and TailwindCSS.

---

## ✨ Features

- 🔍 **Player Search**: Instantly find players using their Account ID or exact Profile Name.
- 👤 **Comprehensive Profile**: View MMR, Rank, overall Win/Loss ratio, and total games played.
- 📊 **Hero Statistics**: Track your performance across different heroes (Winrate, KDA, GPM/XPM).
- 🤝 **Peers & Pro Players**: See who you've played with the most and view encounters with Professional Players.
- 🏆 **Rank History**: Monitor your medal progression and historical hero rankings over time.
- 🗺️ **Wardmap**: Visualized heatmaps of Observer and Sentry ward placements on the Dota 2 map.
- 💬 **Wordcloud**: See the most frequent words you (and others) have typed in All-Chat.
- 📈 **Time Analysis**: Histogram area charts for match duration, kills, deaths, assists, and gold.
- ⚔️ **Matchups**: Analyze your winrates against specific enemy heroes.
- 🌓 **Dark/Light Mode**: Dota 2 themed user interface with toggleable themes.

## 🚀 Prerequisites

- PHP 7.4 or higher
- Composer (optional, if you rely on any PHP dependencies in the future)
- A local server environment like **Laravel Valet**, XAMPP, or MAMP.

## 🛠️ Installation & Setup

1. **Clone the repository:**
   ```bash
   git clone https://github.com/ahmadngiliyun00/dota2-dashboard.git
   cd dota2-dashboard
   ```

2. **Configure Environment:**
   Copy the example `.env` file and set up your variables if needed:
   ```bash
   cp .env.example .env
   ```
   *Note: OpenDota API can work without an API key under default rate limits. Providing one in your `.env` increases your request allowance.*

3. **Serve the Application:**
   If you use **Laravel Valet**, you can access it immediately at:
   ```
   http://dota2-dashboard.test/
   ```
   *Alternatively, use the built-in PHP server:*
   ```bash
   php -S localhost:8000
   ```
   And visit `http://localhost:8000` in your browser.

## 🏗️ Project Structure

- `api.php`: The backend script acting as a proxy and caching layer for the OpenDota API.
- `index.php`: The main entry point containing the frontend layout structure.
- `js/dashboard.js`: The core frontend rendering logic for fetching APIs, updating the DOM, and drawing charts.
- `css/style.css`: Core Tailwind directives and custom animation utilities.
- `.cache/`: Auto-generated folder storing transient API responses to reduce rate-limiting.

## 📄 License

This project is open-sourced software licensed under the [MIT license](LICENSE).

## 👤 Author

**Ahmad Ngiliyun**

- 🐙 **GitHub**: [@ahmadngiliyun00](https://github.com/ahmadngiliyun00)
- 🎮 **Steam**: [ahmadngiliyun00](https://steamcommunity.com/id/ahmadngiliyun00/)
- 🔗 **LinkedIn**: [Ahmad Ngiliyun](https://www.linkedin.com/in/ahmadngiliyun00/)
