# ReonCash Backend

ReonCash is a comprehensive fintech application backend built with Laravel, providing digital wallet services, payment processing, virtual cards, bill payments, flight bookings, crypto services, and more. It integrates with multiple financial service providers and offers a robust API infrastructure for seamless digital transactions.

## Features

- **Digital Wallets**: Manage user wallets with support for multiple currencies including NGN and USDT
- **Crypto Services**: Crypto wallet management, deposits, withdrawals, swaps, and provider integrations
- **Payment Processing**: Integration with Paystack, Nomba, SafeHaven, and other payment gateways
- **Virtual Cards**: Create and manage virtual cards for secure online transactions
- **Bill Payments**: Pay for airtime, data, electricity, and other utilities
- **Flight Bookings**: Search and book flights with integrated payment processing
- **KYC Verification**: Comprehensive Know Your Customer processes with identity verification
- **Referral System**: Earn rewards through user referrals
- **Notifications**: Real-time push notifications via Firebase Cloud Messaging
- **Admin Dashboard**: Full administrative control over users, transactions, providers, and platform settings
- **Transaction Management**: Secure transaction processing, tracking, and reconciliation
- **API-First Architecture**: RESTful API designed for mobile and web integrations

## Tech Stack

- **Backend**: Laravel 10 (PHP 8.1+)
- **Database**: PostgreSQL
- **Frontend Assets**: Vite, Axios
- **Authentication**: Laravel Sanctum
- **Payments**: Paystack, Nomba, SafeHaven
- **Crypto Providers**: Quidax and other crypto integrations
- **Notifications**: Firebase Cloud Messaging
- **OCR**: Tesseract for document processing
- **PDF Generation**: DomPDF
- **Permissions**: Spatie Laravel Permission
- **Caching**: Redis (Predis)
- **Queue Processing**: Laravel Queue System

## Prerequisites

- PHP 8.1 or higher
- Composer
- Node.js and npm
- PostgreSQL
- Redis (optional, for caching and queues)

## Installation

1. **Clone the repository**

```bash
git clone https://github.com/your-repo/reoncash-backend.git
cd reoncash-backend
