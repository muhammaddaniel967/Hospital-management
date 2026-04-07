# MedHospital Admin API Documentation

## Base URL
- Admin API: `/admin/modules/pharmacy_modules/medicine-api.php`
- Public API: (if needed, add here)

## Authentication
All admin endpoints require admin session. Use `requireAdmin()` in PHP.

## Medicine Management API

### GET - List Medicines
**Endpoint:** `medicine-api.php?action=list`

**Query Parameters:**
- `view` (optional): `manage`, `inventory`, `lowstock`, `expiry`, `report`
- `search` (optional): Search term for name/code/category
- `filter` (optional): `all`, `lowstock`, `expiring`, `expired`

**Response:**
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "medicine_name": "Paracetamol 500mg",
      "medicine_code": "PAR500",
      "category": "Medication",
      "quantity_stock": 500,
      "unit_price": "5.99",
      "expiry_date": "2025-12-31",
      "description": "Pain reliever",
      "status": "In Stock",
      "created_at": "2024-01-01 00:00:00"
    }
  ]
}
```

### GET - Get Single Medicine
**Endpoint:** `medicine-api.php?action=get&id={id}`

**Response:**
```json
{
  "success": true,
  "data": {
    "id": 1,
    "medicine_name": "Paracetamol 500mg",
    ...
  }
}
```

### GET - Get Statistics
**Endpoint:** `medicine-api.php?action=stats`

**Response:**
```json
{
  "success": true,
  "data": {
    "total": 100,
    "lowStock": 5,
    "expiring": 3,
    "expired": 1,
    "outOfStock": 2
  }
}
```

### POST - Add Medicine
**Endpoint:** `medicine-api.php`

**Body (FormData):**
- `action`: `add`
- `medicine_name`: (required) string
- `medicine_code`: (optional) string
- `category`: (optional) string
- `quantity_stock`: (required) integer, min 0
- `unit_price`: (optional) decimal
- `expiry_date`: (optional) date (YYYY-MM-DD)
- `description`: (optional) text

**Response:**
```json
{
  "success": true,
  "message": "Medicine added successfully",
  "id": 123
}
```

### POST - Update Medicine
**Endpoint:** `medicine-api.php`

**Body (FormData):**
- `action`: `update`
- `id`: (required) integer
- `medicine_name`: (required) string
- ... (same fields as add)

**Response:**
```json
{
  "success": true,
  "message": "Medicine updated successfully",
  "id": 123
}
```

### POST - Delete Medicine
**Endpoint:** `medicine-api.php`

**Body (FormData):**
- `action`: `delete`
- `id`: (required) integer

**Response:**
```json
{
  "success": true,
  "message": "Medicine deleted successfully"
}
```

## Dispense API

### POST - Dispense Medication
**Endpoint:** `dispense.php`

**Body (FormData):**
- `ajax`: `1`
- `action`: `dispense`
- `medicine_id`: (required) integer
- `quantity`: (required) integer, min 1, max = available stock

**Response:**
```json
{
  "success": true,
  "message": "Medication dispensed successfully!",
  "newStock": 450
}
```

## Error Responses
All endpoints return error in this format:
```json
{
  "success": false,
  "message": "Error description"
}
```
